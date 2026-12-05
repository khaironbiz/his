<?php

declare(strict_types=1);

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Append-only writer to `audit.audit_events` (INSERT only, never UPDATE/DELETE).
 */
final class AuditEventLogger implements AuditEventLoggerInterface
{
    public function log(
        string $eventType,
        ?string $actorUserId = null,
        ?string $patientId = null,
        array $metadata = [],
        ?string $ipAddress = null,
    ): string {
        $id = (string) Str::uuid();
        $tenantId = TenantContext::id();

        if ($tenantId === null) {
            return $id;
        }

        DB::table(SchemaTable::name('audit.audit_events'))->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'actor_user_id' => $actorUserId,
            'patient_id' => $patientId,
            'event_type' => $eventType,
            'ip_address' => $ipAddress ?? request()?->ip(),
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);

        return $id;
    }
}
