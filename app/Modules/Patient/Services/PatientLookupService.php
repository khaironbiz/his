<?php

declare(strict_types=1);

namespace App\Modules\Patient\Services;

use App\Modules\Patient\Contracts\PatientLookupInterface;
use App\Modules\Patient\Models\Patient;
use Illuminate\Support\Collection;

final class PatientLookupService implements PatientLookupInterface
{
    public function search(?string $query = null, int $limit = 30): Collection
    {
        $builder = Patient::query()->orderBy('full_name');

        if ($query !== null && trim($query) !== '') {
            $term = trim($query);
            $builder->where(static function ($q) use ($term): void {
                $q->where('mrn', 'like', "%{$term}%")
                    ->orWhere('full_name', 'like', "%{$term}%");
            });
        }

        return $builder->limit($limit)->get();
    }

    public function findOrFail(string $patientId): Patient
    {
        return Patient::query()->findOrFail($patientId);
    }
}
