<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\DTOs\SavePractitionerDto;
use App\Modules\Master\Domain\Events\PractitionerUpdated;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\PractitionerRole;
use App\Modules\Master\Models\Profession;
use App\Modules\Master\Models\Schedule;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PractitionerService
{
    public function __construct(
        private readonly FhirPractitionerPayloadBuilder $fhirBuilder,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function create(SavePractitionerDto $dto, ?string $actorUserId = null): Practitioner
    {
        $tenantId = (string) TenantContext::id();

        $this->assertProfessionValid($dto->professionId);
        if ($dto->userId !== null) {
            $this->assertUserLinkable($dto->userId);
        }

        $nikHash = $dto->nik !== null ? $this->hashNik($tenantId, $dto->nik) : null;
        $this->assertUniqueIdentifiers($dto, $nikHash);

        return DB::transaction(function () use ($dto, $nikHash, $tenantId, $actorUserId): Practitioner {
            /** @var Practitioner $practitioner */
            $practitioner = Practitioner::query()->create([
                'user_id' => $dto->userId,
                'profession_id' => $dto->professionId,
                'full_name' => trim($dto->fullName),
                'prefix_title' => $this->nullableTrim($dto->prefixTitle),
                'suffix_title' => $this->nullableTrim($dto->suffixTitle),
                'nik_encrypted' => $dto->nik !== null ? trim($dto->nik) : null,
                'nik_hash' => $nikHash,
                'gender' => $dto->gender,
                'birth_date' => $dto->birthDate,
                'phone' => $this->nullableTrim($dto->phone),
                'email' => $this->nullableTrim($dto->email),
                'str_number' => $this->nullableTrim($dto->strNumber),
                'str_issued_at' => $dto->strIssuedAt,
                'str_valid_until' => $dto->strIsLifetime ? null : $dto->strValidUntil,
                'str_is_lifetime' => $dto->strIsLifetime,
                'sip_number' => $this->nullableTrim($dto->sipNumber),
                'sip_issued_at' => $dto->sipIssuedAt,
                'sip_valid_until' => $dto->sipValidUntil,
                'ihs_practitioner_id' => $this->nullableTrim($dto->ihsPractitionerId),
                'bpjs_dpjp_code' => $this->nullableTrim($dto->bpjsDpjpCode),
                'specialty' => $this->nullableTrim($dto->specialty),
                'specialty_code' => $this->nullableTrim($dto->specialtyCode),
                'employment_type' => $dto->employmentType,
                'is_active' => $dto->isActive,
                'fhir_id' => $this->nullableTrim($dto->fhirId),
            ]);

            $practitioner->forceFill([
                'fhir_payload' => $this->fhirBuilder->build($practitioner),
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.practitioner.created',
                actorUserId: $actorUserId,
                metadata: [
                    'practitioner_id' => $practitioner->id,
                    'profession_id' => $practitioner->profession_id,
                    'user_id' => $practitioner->user_id,
                    'ihs_practitioner_id' => $practitioner->ihs_practitioner_id,
                    'bpjs_dpjp_code' => $practitioner->bpjs_dpjp_code,
                    'nik_updated' => $dto->nik !== null,
                ],
            );

            event(new PractitionerUpdated($practitioner->id, $tenantId));

            return $practitioner->refresh()->load(['profession', 'user']);
        });
    }

    /**
     * @throws ValidationException
     */
    public function update(Practitioner $practitioner, SavePractitionerDto $dto, ?string $actorUserId = null): Practitioner
    {
        $tenantId = (string) TenantContext::id();

        $this->assertProfessionValid($dto->professionId);

        if ($dto->userId !== null && $dto->userId !== $practitioner->user_id) {
            $this->assertUserLinkable($dto->userId, ignorePractitionerId: $practitioner->id);
        }

        if ($practitioner->is_active && ! $dto->isActive) {
            $this->assertNoActiveSchedules($practitioner->id);
        }

        $nikHash = $practitioner->nik_hash;
        $nikUpdated = false;
        if ($dto->clearNik) {
            $nikHash = null;
            $nikUpdated = true;
        } elseif ($dto->nik !== null && trim($dto->nik) !== '') {
            $nikHash = $this->hashNik($tenantId, $dto->nik);
            $nikUpdated = true;
        }

        $this->assertUniqueIdentifiers($dto, $nikHash, ignorePractitionerId: $practitioner->id);

        return DB::transaction(function () use ($practitioner, $dto, $nikHash, $nikUpdated, $tenantId, $actorUserId): Practitioner {
            $attributes = [
                'profession_id' => $dto->professionId,
                'full_name' => trim($dto->fullName),
                'prefix_title' => $this->nullableTrim($dto->prefixTitle),
                'suffix_title' => $this->nullableTrim($dto->suffixTitle),
                'gender' => $dto->gender,
                'birth_date' => $dto->birthDate,
                'phone' => $this->nullableTrim($dto->phone),
                'email' => $this->nullableTrim($dto->email),
                'str_number' => $this->nullableTrim($dto->strNumber),
                'str_issued_at' => $dto->strIssuedAt,
                'str_valid_until' => $dto->strIsLifetime ? null : $dto->strValidUntil,
                'str_is_lifetime' => $dto->strIsLifetime,
                'sip_number' => $this->nullableTrim($dto->sipNumber),
                'sip_issued_at' => $dto->sipIssuedAt,
                'sip_valid_until' => $dto->sipValidUntil,
                'ihs_practitioner_id' => $this->nullableTrim($dto->ihsPractitionerId),
                'bpjs_dpjp_code' => $this->nullableTrim($dto->bpjsDpjpCode),
                'specialty' => $this->nullableTrim($dto->specialty),
                'specialty_code' => $this->nullableTrim($dto->specialtyCode),
                'employment_type' => $dto->employmentType,
                'is_active' => $dto->isActive,
                'fhir_id' => $this->nullableTrim($dto->fhirId),
            ];

            if ($dto->clearNik) {
                $attributes['nik_encrypted'] = null;
                $attributes['nik_hash'] = null;
            } elseif ($dto->nik !== null && trim($dto->nik) !== '') {
                $attributes['nik_encrypted'] = trim($dto->nik);
                $attributes['nik_hash'] = $nikHash;
            }

            $wasActive = $practitioner->is_active;
            $practitioner->forceFill($attributes)->save();

            if ($wasActive && ! $dto->isActive) {
                PractitionerRole::query()
                    ->where('practitioner_id', $practitioner->id)
                    ->where('is_active', true)
                    ->update(['is_active' => false, 'is_primary' => false]);
            }

            $practitioner->forceFill([
                'fhir_payload' => $this->fhirBuilder->build($practitioner),
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.practitioner.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'practitioner_id' => $practitioner->id,
                    'profession_id' => $practitioner->profession_id,
                    'is_active' => $practitioner->is_active,
                    'nik_updated' => $nikUpdated,
                ],
            );

            event(new PractitionerUpdated($practitioner->id, $tenantId));

            return $practitioner->refresh()->load(['profession', 'user']);
        });
    }

    /**
     * Links or unlinks an IAM user account to/from the practitioner (0..1 per tenant).
     *
     * @throws ValidationException
     */
    public function syncUserLink(Practitioner $practitioner, ?string $userId, ?string $actorUserId = null): Practitioner
    {
        $tenantId = (string) TenantContext::id();
        $previousUserId = $practitioner->user_id;

        if ($userId !== null) {
            $this->assertUserLinkable($userId, ignorePractitionerId: $practitioner->id);
        }

        return DB::transaction(function () use ($practitioner, $userId, $previousUserId, $tenantId, $actorUserId): Practitioner {
            $practitioner->forceFill(['user_id' => $userId])->save();

            $eventType = $userId !== null
                ? 'master.practitioner.user_linked'
                : 'master.practitioner.user_unlinked';

            $this->auditLogger->log(
                eventType: $eventType,
                actorUserId: $actorUserId,
                metadata: [
                    'practitioner_id' => $practitioner->id,
                    'previous_user_id' => $previousUserId,
                    'user_id' => $userId,
                ],
            );

            event(new PractitionerUpdated($practitioner->id, $tenantId));

            return $practitioner->refresh()->load(['profession', 'user']);
        });
    }

    /**
     * Safely toggles active status with hard-guard against active schedules.
     *
     * @throws ValidationException
     */
    public function toggleActive(Practitioner $practitioner, ?string $actorUserId = null): Practitioner
    {
        $tenantId = (string) TenantContext::id();
        $targetActive = ! $practitioner->is_active;

        if (! $targetActive) {
            $this->assertNoActiveSchedules($practitioner->id);
        }

        return DB::transaction(function () use ($practitioner, $targetActive, $tenantId, $actorUserId): Practitioner {
            Practitioner::query()->whereKey($practitioner->id)->lockForUpdate()->first();

            $practitioner->forceFill(['is_active' => $targetActive])->save();

            if (! $targetActive) {
                PractitionerRole::query()
                    ->where('practitioner_id', $practitioner->id)
                    ->where('is_active', true)
                    ->update(['is_active' => false, 'is_primary' => false]);
            }

            $practitioner->forceFill([
                'fhir_payload' => $this->fhirBuilder->build($practitioner),
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.practitioner.status_changed',
                actorUserId: $actorUserId,
                metadata: [
                    'practitioner_id' => $practitioner->id,
                    'is_active' => $targetActive,
                ],
            );

            event(new PractitionerUpdated($practitioner->id, $tenantId));

            return $practitioner->refresh();
        });
    }

    /**
     * Read-only search for IAM users in the current tenant that are not yet linked to another practitioner.
     *
     * @return Collection<int, User>
     */
    public function searchLinkableUsers(string $search = '', ?string $currentPractitionerId = null, int $limit = 20): Collection
    {
        $linkedUserIds = Practitioner::query()
            ->whereNotNull('user_id')
            ->when($currentPractitionerId !== null, fn ($q) => $q->whereKeyNot($currentPractitionerId))
            ->pluck('user_id')
            ->all();

        return User::query()
            ->where('is_active', true)
            ->when($linkedUserIds !== [], fn ($q) => $q->whereNotIn('id', $linkedUserIds))
            ->when(trim($search) !== '', function ($q) use ($search): void {
                $needle = '%'.mb_strtolower(trim($search)).'%';
                $q->where(function ($inner) use ($needle): void {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(username) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$needle]);
                });
            })
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'username', 'email']);
    }

    public function hashNik(string $tenantId, string $nik): string
    {
        $normalized = preg_replace('/\D+/', '', trim($nik)) ?? trim($nik);

        return hash_hmac('sha256', $tenantId.':'.$normalized, (string) config('app.key'));
    }

    /**
     * @throws ValidationException
     */
    private function assertProfessionValid(string $professionId): void
    {
        $profession = Profession::query()->find($professionId);
        if ($profession === null || ! $profession->is_active) {
            throw ValidationException::withMessages([
                'profession_id' => 'Profesi yang dipilih tidak ditemukan atau tidak aktif.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertUserLinkable(string $userId, ?string $ignorePractitionerId = null): void
    {
        $user = User::query()->find($userId);
        if ($user === null) {
            throw ValidationException::withMessages([
                'user_id' => 'Akun IAM tidak ditemukan pada rumah sakit ini.',
            ]);
        }

        $alreadyLinked = Practitioner::query()
            ->where('user_id', $userId)
            ->when($ignorePractitionerId !== null, fn ($q) => $q->whereKeyNot($ignorePractitionerId))
            ->exists();

        if ($alreadyLinked) {
            throw ValidationException::withMessages([
                'user_id' => sprintf('Akun %s (@%s) sudah tertaut ke profil praktisi lain.', $user->name, $user->username),
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertUniqueIdentifiers(
        SavePractitionerDto $dto,
        ?string $nikHash,
        ?string $ignorePractitionerId = null,
    ): void {
        $checks = [
            'ihs_practitioner_id' => [$this->nullableTrim($dto->ihsPractitionerId), 'ID IHS Practitioner SATUSEHAT sudah digunakan praktisi lain di RS ini.'],
            'bpjs_dpjp_code' => [$this->nullableTrim($dto->bpjsDpjpCode), 'Kode DPJP BPJS sudah digunakan praktisi lain di RS ini.'],
            'str_number' => [$this->nullableTrim($dto->strNumber), 'Nomor STR sudah terdaftar pada praktisi lain di RS ini.'],
            'nik_hash' => [$nikHash, 'NIK sudah terdaftar pada praktisi lain di RS ini.'],
        ];

        $errors = [];
        foreach ($checks as $column => [$value, $message]) {
            if ($value === null) {
                continue;
            }

            $exists = Practitioner::query()
                ->where($column, $value)
                ->when($ignorePractitionerId !== null, fn ($q) => $q->whereKeyNot($ignorePractitionerId))
                ->exists();

            if ($exists) {
                $field = $column === 'nik_hash' ? 'nik' : $column;
                $errors[$field] = $message;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertNoActiveSchedules(string $practitionerId): void
    {
        $roleIds = PractitionerRole::query()
            ->where('practitioner_id', $practitionerId)
            ->pluck('id')
            ->all();

        if ($roleIds === []) {
            return;
        }

        $activeScheduleCount = Schedule::query()
            ->whereIn('practitioner_role_id', $roleIds)
            ->where('is_active', true)
            ->count();

        if ($activeScheduleCount > 0) {
            throw ValidationException::withMessages([
                'is_active' => sprintf(
                    'Praktisi tidak dapat dinonaktifkan karena masih memiliki %d jadwal praktik aktif. Nonaktifkan jadwal terlebih dahulu.',
                    $activeScheduleCount,
                ),
            ]);
        }
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
