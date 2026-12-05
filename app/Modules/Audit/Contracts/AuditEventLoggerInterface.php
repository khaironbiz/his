<?php

declare(strict_types=1);

namespace App\Modules\Audit\Contracts;

/**
 * Cross-module contract for append-only security and access audit logging.
 */
interface AuditEventLoggerInterface
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        string $eventType,
        ?string $actorUserId = null,
        ?string $patientId = null,
        array $metadata = [],
        ?string $ipAddress = null,
    ): string;
}
