<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Contracts\TenantSettingsInterface;
use App\Modules\Master\Domain\DTOs\SettingDefinitionDto;
use App\Modules\Master\Domain\DTOs\UpdateTenantSettingGroupDto;
use App\Modules\Master\Domain\Enums\TenantSettingGroup;
use App\Modules\Master\Domain\Enums\TenantSettingValueType;
use App\Modules\Master\Domain\Events\TenantSettingsUpdated;
use App\Modules\Master\Models\Tenant;
use App\Modules\Master\Models\TenantSetting;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Schema-driven, Redis-cached, RLS-isolated Tenant Settings service (`master.tenant_settings`).
 */
final class TenantSettingService implements TenantSettingsInterface
{
    public const CACHE_TTL_SECONDS = 3600;

    public const REDACTED_PLACEHOLDER = '[REDACTED]';

    public function __construct(
        private readonly TenantSettingRegistry $registry,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function cacheKey(string $tenantId): string
    {
        return "his:tenant_settings:{$tenantId}";
    }

    public function get(string $key, mixed $default = null, ?string $tenantId = null): mixed
    {
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        $definition = $this->registry->find($key);

        if ($resolvedTenantId !== null) {
            $stored = $this->loadStoredRows($resolvedTenantId);
            if (array_key_exists($key, $stored)) {
                return $this->unpackStoredValue($stored[$key], $definition);
            }
        }

        if ($definition !== null) {
            $fallback = $this->resolveFallbackValue($definition, $resolvedTenantId);
            if ($fallback !== null) {
                return $this->castValue($fallback, $definition->type);
            }

            return $default ?? $definition->default;
        }

        return $default;
    }

    public function getString(string $key, string $default = '', ?string $tenantId = null): string
    {
        $value = $this->get($key, $default, $tenantId);

        return is_scalar($value) ? (string) $value : $default;
    }

    public function getInt(string $key, int $default = 0, ?string $tenantId = null): int
    {
        $value = $this->get($key, $default, $tenantId);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function getFloat(string $key, float $default = 0.0, ?string $tenantId = null): float
    {
        $value = $this->get($key, $default, $tenantId);

        return is_numeric($value) ? (float) $value : $default;
    }

    public function getBool(string $key, bool $default = false, ?string $tenantId = null): bool
    {
        $value = $this->get($key, $default, $tenantId);

        if (is_bool($value)) {
            return $value;
        }

        if (is_scalar($value)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        return $default;
    }

    public function getGroup(string $group, ?string $tenantId = null): array
    {
        $groupEnum = TenantSettingGroup::tryFrom($group);
        if ($groupEnum === null) {
            return [];
        }

        $result = [];
        foreach ($this->registry->forGroup($groupEnum) as $definition) {
            $result[$definition->key] = $this->get($definition->key, $definition->default, $tenantId);
        }

        return $result;
    }

    public function invalidateCache(?string $tenantId = null): void
    {
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        if ($resolvedTenantId !== null) {
            Cache::forget($this->cacheKey($resolvedTenantId));
        }
    }

    /**
     * Atomically update all settings belonging to an editable group.
     *
     * @return array<int, string> List of setting keys that actually changed
     *
     * @throws ValidationException
     */
    public function updateGroup(UpdateTenantSettingGroupDto $dto, ?string $actorUserId = null): array
    {
        if ($dto->group->isReadOnly()) {
            throw ValidationException::withMessages([
                'group' => 'Grup pengaturan sistem bersifat hanya-baca dan tidak dapat diubah dari halaman ini.',
            ]);
        }

        $tenantId = TenantContext::id();
        if ($tenantId === null) {
            throw ValidationException::withMessages([
                'tenant' => 'Konteks tenant RS tidak ditemukan.',
            ]);
        }

        $definitions = $this->registry->forGroup($dto->group);
        $clearSecrets = array_flip($dto->clearSecrets);

        // Reject any attempted injection of system-locked keys.
        foreach (array_keys($dto->values) as $incomingKey) {
            if ($this->registry->isSystemLockedKey((string) $incomingKey)) {
                throw ValidationException::withMessages([
                    'values' => "Key sistem '{$incomingKey}' dikunci dan tidak dapat dimodifikasi.",
                ]);
            }
        }

        $changedKeys = [];
        $auditChanges = [];

        DB::transaction(function () use ($dto, $definitions, $clearSecrets, $tenantId, $actorUserId, &$changedKeys, &$auditChanges): void {
            /** @var Collection<string, TenantSetting> $existingRows */
            $existingRows = TenantSetting::query()
                ->whereIn('key', array_keys($definitions))
                ->lockForUpdate()
                ->get()
                ->keyBy('key');

            $lastTouchedModel = null;

            foreach ($definitions as $definition) {
                if ($definition->isSystemLocked || $this->registry->isSystemLockedKey($definition->key)) {
                    continue;
                }

                $existing = $existingRows->get($definition->key);
                $oldResolved = $existing !== null
                    ? $this->unpackStoredValue([
                        'value' => $existing->value,
                        'is_encrypted' => $existing->is_encrypted,
                    ], $definition)
                    : $this->resolveFallbackValue($definition, $tenantId);

                if ($definition->isSecret) {
                    $shouldClear = isset($clearSecrets[$definition->key]);
                    $rawSecret = $dto->values[$definition->key] ?? null;
                    $trimmedSecret = is_string($rawSecret) ? trim($rawSecret) : '';

                    if ($shouldClear) {
                        if ($existing !== null) {
                            $existing->delete();
                            $changedKeys[] = $definition->key;
                            $auditChanges[$definition->key] = [
                                'old' => self::REDACTED_PLACEHOLDER,
                                'new' => null,
                                'action' => 'cleared',
                            ];
                        }

                        continue;
                    }

                    // Blank secret input means "keep existing encrypted secret untouched".
                    if ($trimmedSecret === '') {
                        continue;
                    }

                    $model = TenantSetting::query()->updateOrCreate(
                        ['key' => $definition->key],
                        [
                            'group' => $dto->group->value,
                            'value' => ['ciphertext' => Crypt::encryptString($trimmedSecret)],
                            'is_encrypted' => true,
                            'updated_by' => $actorUserId,
                        ],
                    );

                    $lastTouchedModel = $model;
                    $changedKeys[] = $definition->key;
                    $auditChanges[$definition->key] = [
                        'old' => $existing !== null ? self::REDACTED_PLACEHOLDER : null,
                        'new' => self::REDACTED_PLACEHOLDER,
                        'action' => 'rotated',
                    ];

                    continue;
                }

                if (! array_key_exists($definition->key, $dto->values)) {
                    continue;
                }

                $newTyped = $this->castValue($dto->values[$definition->key], $definition->type);

                if ($existing !== null && $oldResolved === $newTyped) {
                    continue;
                }

                if ($existing === null && $oldResolved === $newTyped) {
                    continue;
                }

                $model = TenantSetting::query()->updateOrCreate(
                    ['key' => $definition->key],
                    [
                        'group' => $dto->group->value,
                        'value' => ['v' => $newTyped],
                        'is_encrypted' => false,
                        'updated_by' => $actorUserId,
                    ],
                );

                $lastTouchedModel = $model;
                $changedKeys[] = $definition->key;
                $auditChanges[$definition->key] = [
                    'old' => $oldResolved,
                    'new' => $newTyped,
                ];
            }

            if ($changedKeys !== []) {
                $this->auditLogger->log(
                    eventType: 'master.tenant_settings.updated',
                    actorUserId: $actorUserId,
                    metadata: [
                        'group' => $dto->group->value,
                        'changed_keys' => $changedKeys,
                        'changes' => $auditChanges,
                    ],
                );

                if ($dto->group->requiresProvenance() && $lastTouchedModel !== null) {
                    $lastTouchedModel->recordProvenance(
                        activityCode: 'UPDATE',
                        reason: "Perubahan pengaturan RS grup {$dto->group->value}: ".implode(', ', $changedKeys),
                        agentId: $actorUserId,
                    );
                }
            }

            DB::afterCommit(function () use ($tenantId, $dto, $changedKeys, $actorUserId): void {
                $this->invalidateCache($tenantId);

                if ($changedKeys !== []) {
                    event(new TenantSettingsUpdated(
                        tenantId: $tenantId,
                        group: $dto->group->value,
                        changedKeys: $changedKeys,
                        actorUserId: $actorUserId,
                    ));
                }
            });
        });

        return $changedKeys;
    }

    /**
     * Reset all non-system overrides in an editable group back to system defaults.
     *
     * @return int Number of deleted override rows
     *
     * @throws ValidationException
     */
    public function resetGroup(TenantSettingGroup $group, ?string $actorUserId = null): int
    {
        if ($group->isReadOnly()) {
            throw ValidationException::withMessages([
                'group' => 'Grup pengaturan sistem tidak dapat direset.',
            ]);
        }

        $tenantId = TenantContext::id();
        if ($tenantId === null) {
            throw ValidationException::withMessages([
                'tenant' => 'Konteks tenant RS tidak ditemukan.',
            ]);
        }

        $allowedKeys = array_values(array_filter(
            array_keys($this->registry->forGroup($group)),
            fn (string $key): bool => ! $this->registry->isSystemLockedKey($key),
        ));

        $deletedCount = 0;

        DB::transaction(function () use ($group, $allowedKeys, $tenantId, $actorUserId, &$deletedCount): void {
            $rows = TenantSetting::query()
                ->whereIn('key', $allowedKeys)
                ->lockForUpdate()
                ->get();

            $deletedKeys = $rows->pluck('key')->all();
            $deletedCount = count($deletedKeys);

            if ($deletedCount > 0) {
                TenantSetting::query()
                    ->whereIn('id', $rows->pluck('id')->all())
                    ->delete();

                $this->auditLogger->log(
                    eventType: 'master.tenant_settings.reset',
                    actorUserId: $actorUserId,
                    metadata: [
                        'group' => $group->value,
                        'reset_keys' => $deletedKeys,
                    ],
                );
            }

            DB::afterCommit(function () use ($tenantId, $group, $deletedKeys, $actorUserId): void {
                $this->invalidateCache($tenantId);

                if ($deletedKeys !== []) {
                    event(new TenantSettingsUpdated(
                        tenantId: $tenantId,
                        group: $group->value,
                        changedKeys: $deletedKeys,
                        actorUserId: $actorUserId,
                    ));
                }
            });
        });

        return $deletedCount;
    }

    /**
     * Build sanitized view items for a group (secret plaintext is NEVER returned).
     *
     * @return array<int, array{
     *     definition: SettingDefinitionDto,
     *     field_name: string,
     *     value: mixed,
     *     default_display: mixed,
     *     is_overridden: bool,
     *     has_secret: bool,
     *     updated_at: ?string,
     * }>
     */
    public function buildGroupViewItems(TenantSettingGroup $group, ?string $tenantId = null): array
    {
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        $stored = $resolvedTenantId !== null ? $this->loadStoredRows($resolvedTenantId) : [];

        $items = [];
        foreach ($this->registry->forGroup($group) as $definition) {
            $hasOverride = array_key_exists($definition->key, $stored);
            $row = $hasOverride ? $stored[$definition->key] : null;

            $value = null;
            $hasSecret = false;

            if ($definition->isSecret) {
                $hasSecret = $hasOverride && ! empty($row['value']['ciphertext'] ?? null);
            } else {
                $value = $hasOverride
                    ? $this->unpackStoredValue($row, $definition)
                    : ($this->resolveFallbackValue($definition, $resolvedTenantId) ?? $definition->default);
            }

            $items[] = [
                'definition' => $definition,
                'field_name' => TenantSettingRegistry::formFieldName($definition->key),
                'value' => $value,
                'default_display' => $this->resolveFallbackValue($definition, $resolvedTenantId) ?? $definition->default,
                'is_overridden' => $hasOverride,
                'has_secret' => $hasSecret,
                'updated_at' => $row['updated_at'] ?? null,
            ];
        }

        return $items;
    }

    /**
     * Count custom overrides per editable group for sidebar/tab badges & KPI summary.
     *
     * @return array{
     *     total_overrides: int,
     *     per_group: array<string, int>,
     *     satusehat_enabled: bool,
     *     bpjs_enabled: bool,
     *     idle_timeout_minutes: int,
     *     max_failed_attempts: int,
     *     last_updated_at: ?string,
     * }
     */
    public function buildDashboardSummary(?string $tenantId = null): array
    {
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        $stored = $resolvedTenantId !== null ? $this->loadStoredRows($resolvedTenantId) : [];

        $perGroup = [];
        foreach (TenantSettingGroup::cases() as $group) {
            $perGroup[$group->value] = 0;
        }

        $totalOverrides = 0;
        $lastUpdatedAt = null;

        foreach ($stored as $key => $row) {
            if ($this->registry->isSystemLockedKey($key)) {
                continue;
            }

            $definition = $this->registry->find($key);
            if ($definition === null) {
                continue;
            }

            $perGroup[$definition->group->value] = ($perGroup[$definition->group->value] ?? 0) + 1;
            $totalOverrides++;

            $rowUpdatedAt = $row['updated_at'] ?? null;
            if (is_string($rowUpdatedAt) && ($lastUpdatedAt === null || $rowUpdatedAt > $lastUpdatedAt)) {
                $lastUpdatedAt = $rowUpdatedAt;
            }
        }

        return [
            'total_overrides' => $totalOverrides,
            'per_group' => $perGroup,
            'satusehat_enabled' => $this->getBool('integration.satusehat.enabled', false, $resolvedTenantId),
            'bpjs_enabled' => $this->getBool('integration.bpjs.enabled', false, $resolvedTenantId),
            'idle_timeout_minutes' => $this->getInt('security.idle_timeout_minutes', 20, $resolvedTenantId),
            'max_failed_attempts' => $this->getInt('security.max_failed_attempts', 5, $resolvedTenantId),
            'last_updated_at' => $lastUpdatedAt,
        ];
    }

    /**
     * Fetch recent append-only audit events for tenant_settings changes (read-only).
     *
     * @return Collection<int, object>
     */
    public function recentAuditLogs(int $limit = 10): Collection
    {
        $tenantId = TenantContext::id();
        if ($tenantId === null) {
            return collect();
        }

        return DB::table(SchemaTable::name('audit.audit_events').' as ae')
            ->leftJoin(SchemaTable::name('master.users').' as u', 'u.id', '=', 'ae.actor_user_id')
            ->where('ae.tenant_id', $tenantId)
            ->where('ae.event_type', 'like', 'master.tenant_settings.%')
            ->orderByDesc('ae.occurred_at')
            ->limit($limit)
            ->get([
                'ae.id',
                'ae.event_type',
                'ae.metadata',
                'ae.occurred_at',
                'u.name as actor_name',
                'u.username as actor_username',
            ]);
    }

    /**
     * Load all raw `master.tenant_settings` rows for a tenant from Redis cache (or DB).
     *
     * @return array<string, array{value: mixed, is_encrypted: bool, group: string, updated_at: ?string}>
     */
    private function loadStoredRows(string $tenantId): array
    {
        return Cache::remember(
            $this->cacheKey($tenantId),
            self::CACHE_TTL_SECONDS,
            static function () use ($tenantId): array {
                $rows = TenantSetting::query()
                    ->where('tenant_id', $tenantId)
                    ->get(['key', 'group', 'value', 'is_encrypted', 'updated_at']);

                $map = [];
                foreach ($rows as $row) {
                    $map[$row->key] = [
                        'value' => $row->value,
                        'is_encrypted' => (bool) $row->is_encrypted,
                        'group' => (string) ($row->group ?? 'general'),
                        'updated_at' => $row->updated_at?->toIso8601String(),
                    ];
                }

                return $map;
            },
        );
    }

    /**
     * @param  array{value: mixed, is_encrypted: bool}  $row
     */
    private function unpackStoredValue(array $row, ?SettingDefinitionDto $definition): mixed
    {
        $raw = $row['value'];

        if (($row['is_encrypted'] ?? false) === true) {
            $ciphertext = is_array($raw) ? ($raw['ciphertext'] ?? null) : null;
            if (! is_string($ciphertext) || $ciphertext === '') {
                return '';
            }

            try {
                return Crypt::decryptString($ciphertext);
            } catch (Throwable) {
                return '';
            }
        }

        $unwrapped = is_array($raw) && array_key_exists('v', $raw) ? $raw['v'] : $raw;

        return $definition !== null
            ? $this->castValue($unwrapped, $definition->type)
            : $unwrapped;
    }

    private function resolveFallbackValue(SettingDefinitionDto $definition, ?string $tenantId): mixed
    {
        $tenant = $this->resolveTenant($tenantId);

        if ($tenant !== null && $definition->legacyTenantSettingsPath !== null) {
            $legacy = data_get($tenant->settings, $definition->legacyTenantSettingsPath);
            if ($legacy !== null) {
                return $legacy;
            }
        }

        if ($tenant !== null && $definition->tenantAttributeFallback !== null) {
            $attr = $tenant->getAttribute($definition->tenantAttributeFallback);
            if ($attr !== null && $attr !== '') {
                return $attr;
            }
        }

        if ($definition->configFallbackKey !== null) {
            $configured = config($definition->configFallbackKey);
            if ($configured !== null) {
                return $configured;
            }
        }

        return $definition->default;
    }

    private function resolveTenant(?string $tenantId): ?Tenant
    {
        $currentTenant = TenantContext::tenant();
        if ($currentTenant !== null && ($tenantId === null || $currentTenant->id === $tenantId)) {
            return $currentTenant;
        }

        if ($tenantId === null) {
            return null;
        }

        return Tenant::query()->whereKey($tenantId)->first();
    }

    private function castValue(mixed $value, TenantSettingValueType $type): mixed
    {
        return match ($type) {
            TenantSettingValueType::BOOLEAN => is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN),
            TenantSettingValueType::INTEGER => is_numeric($value) ? (int) $value : 0,
            TenantSettingValueType::FLOAT => is_numeric($value) ? round((float) $value, 2) : 0.0,
            TenantSettingValueType::COLOR => is_scalar($value) ? strtoupper(trim((string) $value)) : '',
            TenantSettingValueType::STRING,
            TenantSettingValueType::TEXT,
            TenantSettingValueType::ENUM,
            TenantSettingValueType::EMAIL,
            TenantSettingValueType::URL,
            TenantSettingValueType::SECRET => is_scalar($value) ? trim((string) $value) : '',
        };
    }
}
