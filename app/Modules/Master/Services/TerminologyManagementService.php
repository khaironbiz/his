<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Domain\DTOs\SaveCodeSystemDto;
use App\Modules\Master\Domain\DTOs\SaveTerminologyConceptDto;
use App\Modules\Master\Models\CodeSystem;
use App\Modules\Master\Models\TerminologyConcept;
use Illuminate\Support\Facades\DB;

final class TerminologyManagementService
{
    public function __construct(
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function createCodeSystem(SaveCodeSystemDto $dto, ?string $actorUserId = null): CodeSystem
    {
        return DB::transaction(function () use ($dto, $actorUserId): CodeSystem {
            /** @var CodeSystem $system */
            $system = CodeSystem::query()->create([
                'code' => strtoupper($dto->code),
                'uri' => $dto->uri,
                'name' => $dto->name,
                'description' => $dto->description,
            ]);

            $this->auditLogger->log(
                eventType: 'master.code_system.created',
                actorUserId: $actorUserId,
                metadata: [
                    'code_system_id' => $system->id,
                    'code' => $system->code,
                    'uri' => $system->uri,
                ],
            );

            return $system;
        });
    }

    public function updateCodeSystem(CodeSystem $system, SaveCodeSystemDto $dto, ?string $actorUserId = null): CodeSystem
    {
        return DB::transaction(function () use ($system, $dto, $actorUserId): CodeSystem {
            $system->forceFill([
                'code' => strtoupper($dto->code),
                'uri' => $dto->uri,
                'name' => $dto->name,
                'description' => $dto->description,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.code_system.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'code_system_id' => $system->id,
                    'code' => $system->code,
                    'uri' => $system->uri,
                ],
            );

            return $system->refresh();
        });
    }

    public function createConcept(SaveTerminologyConceptDto $dto, ?string $actorUserId = null): TerminologyConcept
    {
        return DB::transaction(function () use ($dto, $actorUserId): TerminologyConcept {
            /** @var TerminologyConcept $concept */
            $concept = TerminologyConcept::query()->create([
                'code_system_id' => $dto->codeSystemId,
                'code' => $dto->code,
                'display' => $dto->display,
                'definition' => $dto->definition,
                'parent_code' => $dto->parentCode,
                'attributes' => $dto->attributes,
                'is_active' => $dto->isActive,
            ]);

            $this->auditLogger->log(
                eventType: 'master.terminology_concept.created',
                actorUserId: $actorUserId,
                metadata: [
                    'terminology_concept_id' => $concept->id,
                    'code_system_id' => $concept->code_system_id,
                    'code' => $concept->code,
                ],
            );

            return $concept->load('codeSystem');
        });
    }

    public function updateConcept(TerminologyConcept $concept, SaveTerminologyConceptDto $dto, ?string $actorUserId = null): TerminologyConcept
    {
        return DB::transaction(function () use ($concept, $dto, $actorUserId): TerminologyConcept {
            $concept->forceFill([
                'code_system_id' => $dto->codeSystemId,
                'code' => $dto->code,
                'display' => $dto->display,
                'definition' => $dto->definition,
                'parent_code' => $dto->parentCode,
                'attributes' => $dto->attributes,
                'is_active' => $dto->isActive,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.terminology_concept.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'terminology_concept_id' => $concept->id,
                    'code_system_id' => $concept->code_system_id,
                    'code' => $concept->code,
                    'is_active' => $concept->is_active,
                ],
            );

            return $concept->refresh()->load('codeSystem');
        });
    }

    public function toggleConcept(TerminologyConcept $concept, ?string $actorUserId = null): TerminologyConcept
    {
        return DB::transaction(function () use ($concept, $actorUserId): TerminologyConcept {
            $concept->forceFill([
                'is_active' => ! $concept->is_active,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.terminology_concept.toggled',
                actorUserId: $actorUserId,
                metadata: [
                    'terminology_concept_id' => $concept->id,
                    'code_system_id' => $concept->code_system_id,
                    'code' => $concept->code,
                    'is_active' => $concept->is_active,
                ],
            );

            return $concept->refresh();
        });
    }
}
