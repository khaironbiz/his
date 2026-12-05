<?php

declare(strict_types=1);

namespace App\Shared\Traits;

use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Append-only FHIR Provenance recorder for clinical & critical mutations.
 *
 * Writes exclusively via INSERT to `audit.provenances`, `audit.provenance_targets`,
 * and `audit.provenance_agents` (schema `audit` forbids UPDATE/DELETE).
 */
trait RecordProvenance
{
    /**
     * Record an append-only provenance entry for this model instance.
     */
    public function recordProvenance(
        string $activityCode,
        ?string $reason = null,
        ?string $agentType = null,
        ?string $agentId = null,
        ?string $digitalSignature = null,
    ): string {
        $tenantId = TenantContext::id() ?? (string) $this->getAttribute('tenant_id');
        $provenanceId = (string) Str::uuid();
        $now = now();

        [$targetSchema, $targetTable] = $this->resolveQualifiedSchemaAndTable();

        $resolvedAgentId = $agentId ?? (Auth::id() !== null ? (string) Auth::id() : null);
        $resolvedAgentType = $agentType ?? ($resolvedAgentId !== null ? 'user' : 'system');

        DB::table(SchemaTable::name('audit.provenances'))->insert([
            'id' => $provenanceId,
            'tenant_id' => $tenantId,
            'activity_code' => $activityCode,
            'reason' => $reason,
            'recorded_at' => $now,
        ]);

        DB::table(SchemaTable::name('audit.provenance_targets'))->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'provenance_id' => $provenanceId,
            'target_schema' => $targetSchema,
            'target_table' => $targetTable,
            'target_id' => (string) $this->getKey(),
        ]);

        DB::table(SchemaTable::name('audit.provenance_agents'))->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'provenance_id' => $provenanceId,
            'agent_type' => $resolvedAgentType,
            'agent_id' => $resolvedAgentId,
            'digital_signature' => $digitalSignature,
        ]);

        return $provenanceId;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveQualifiedSchemaAndTable(): array
    {
        $rawTable = $this->table ?? $this->getTable();

        if (str_contains($rawTable, '.')) {
            [$schema, $table] = explode('.', $rawTable, 2);

            return [$schema, $table];
        }

        return ['public', $rawTable];
    }
}
