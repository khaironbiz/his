<?php

declare(strict_types=1);

namespace App\Modules\Patient\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

final readonly class PatientRegistered
{
    use Dispatchable;

    public function __construct(
        public string $tenantId,
        public string $patientId,
        public string $mrn,
        public string $registeredByUserId,
    ) {}
}
