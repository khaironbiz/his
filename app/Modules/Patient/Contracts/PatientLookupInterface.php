<?php

declare(strict_types=1);

namespace App\Modules\Patient\Contracts;

use App\Modules\Patient\Models\Patient;
use Illuminate\Support\Collection;

interface PatientLookupInterface
{
    /**
     * @return Collection<int, Patient>
     */
    public function search(?string $query = null, int $limit = 30): Collection;

    public function findOrFail(string $patientId): Patient;
}
