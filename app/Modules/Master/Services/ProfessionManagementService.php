<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Domain\DTOs\SaveProfessionDto;
use App\Modules\Master\Models\Profession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProfessionManagementService
{
    public function __construct(
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function create(SaveProfessionDto $dto, ?string $actorUserId = null): Profession
    {
        return DB::transaction(function () use ($dto, $actorUserId): Profession {
            /** @var Profession $profession */
            $profession = Profession::query()->create([
                'code' => strtoupper($dto->code),
                'name' => $dto->name,
                'is_clinical' => $dto->isClinical,
                'is_active' => $dto->isActive,
                'fhir_code' => $dto->fhirCode,
                'description' => $dto->description,
            ]);

            $this->auditLogger->log(
                eventType: 'master.profession.created',
                actorUserId: $actorUserId,
                metadata: [
                    'profession_id' => $profession->id,
                    'code' => $profession->code,
                    'name' => $profession->name,
                    'is_clinical' => $profession->is_clinical,
                    'is_active' => $profession->is_active,
                    'fhir_code' => $profession->fhir_code,
                ],
            );

            return $profession;
        });
    }

    public function update(Profession $profession, SaveProfessionDto $dto, ?string $actorUserId = null): Profession
    {
        return DB::transaction(function () use ($profession, $dto, $actorUserId): Profession {
            $profession->forceFill([
                'code' => strtoupper($dto->code),
                'name' => $dto->name,
                'is_clinical' => $dto->isClinical,
                'is_active' => $dto->isActive,
                'fhir_code' => $dto->fhirCode,
                'description' => $dto->description,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.profession.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'profession_id' => $profession->id,
                    'code' => $profession->code,
                    'name' => $profession->name,
                    'is_clinical' => $profession->is_clinical,
                    'is_active' => $profession->is_active,
                    'fhir_code' => $profession->fhir_code,
                ],
            );

            return $profession->refresh();
        });
    }

    public function toggle(Profession $profession, ?string $actorUserId = null): Profession
    {
        return DB::transaction(function () use ($profession, $actorUserId): Profession {
            $profession->forceFill([
                'is_active' => ! $profession->is_active,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.profession.toggled',
                actorUserId: $actorUserId,
                metadata: [
                    'profession_id' => $profession->id,
                    'code' => $profession->code,
                    'is_active' => $profession->is_active,
                ],
            );

            return $profession->refresh();
        });
    }

    /**
     * @throws ValidationException
     */
    public function delete(Profession $profession, ?string $actorUserId = null): void
    {
        DB::transaction(function () use ($profession, $actorUserId): void {
            if ($profession->practitioners()->exists()) {
                throw ValidationException::withMessages([
                    'profession' => sprintf(
                        'Profesi %s (%s) tidak dapat dihapus karena masih digunakan oleh data tenaga kesehatan. Gunakan tombol Nonaktifkan sebagai gantinya.',
                        $profession->name,
                        $profession->code,
                    ),
                ]);
            }

            $metadata = [
                'profession_id' => $profession->id,
                'code' => $profession->code,
                'name' => $profession->name,
            ];

            $profession->delete();

            $this->auditLogger->log(
                eventType: 'master.profession.deleted',
                actorUserId: $actorUserId,
                metadata: $metadata,
            );
        });
    }
}
