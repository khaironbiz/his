<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Domain\DTOs\SavePayerDto;
use App\Modules\Master\Domain\DTOs\SavePayerPlanDto;
use App\Modules\Master\Models\Payer;
use App\Modules\Master\Models\PayerPlan;
use Illuminate\Support\Facades\DB;

final class PayerManagementService
{
    public function __construct(
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function createPayer(SavePayerDto $dto, ?string $actorUserId = null): Payer
    {
        return DB::transaction(function () use ($dto, $actorUserId): Payer {
            /** @var Payer $payer */
            $payer = Payer::query()->create([
                'code' => strtoupper($dto->code),
                'name' => $dto->name,
                'type' => $dto->type,
                'is_active' => $dto->isActive,
            ]);

            $this->auditLogger->log(
                eventType: 'master.payer.created',
                actorUserId: $actorUserId,
                metadata: [
                    'payer_id' => $payer->id,
                    'code' => $payer->code,
                    'type' => $dto->type->value,
                ],
            );

            return $payer;
        });
    }

    public function updatePayer(Payer $payer, SavePayerDto $dto, ?string $actorUserId = null): Payer
    {
        return DB::transaction(function () use ($payer, $dto, $actorUserId): Payer {
            $payer->forceFill([
                'code' => strtoupper($dto->code),
                'name' => $dto->name,
                'type' => $dto->type,
                'is_active' => $dto->isActive,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.payer.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'payer_id' => $payer->id,
                    'code' => $payer->code,
                    'type' => $dto->type->value,
                    'is_active' => $payer->is_active,
                ],
            );

            return $payer->refresh();
        });
    }

    public function togglePayer(Payer $payer, ?string $actorUserId = null): Payer
    {
        return DB::transaction(function () use ($payer, $actorUserId): Payer {
            $payer->forceFill([
                'is_active' => ! $payer->is_active,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.payer.toggled',
                actorUserId: $actorUserId,
                metadata: [
                    'payer_id' => $payer->id,
                    'code' => $payer->code,
                    'is_active' => $payer->is_active,
                ],
            );

            return $payer->refresh();
        });
    }

    public function createPlan(Payer $payer, SavePayerPlanDto $dto, ?string $actorUserId = null): PayerPlan
    {
        return DB::transaction(function () use ($payer, $dto, $actorUserId): PayerPlan {
            /** @var PayerPlan $plan */
            $plan = PayerPlan::query()->create([
                'payer_id' => $payer->id,
                'class_name' => $dto->className,
                'coverage_rules' => $dto->coverageRules,
                'is_active' => $dto->isActive,
            ]);

            $this->auditLogger->log(
                eventType: 'master.payer_plan.created',
                actorUserId: $actorUserId,
                metadata: [
                    'payer_id' => $payer->id,
                    'payer_plan_id' => $plan->id,
                    'class_name' => $plan->class_name,
                ],
            );

            return $plan;
        });
    }

    public function updatePlan(PayerPlan $plan, SavePayerPlanDto $dto, ?string $actorUserId = null): PayerPlan
    {
        return DB::transaction(function () use ($plan, $dto, $actorUserId): PayerPlan {
            $plan->forceFill([
                'class_name' => $dto->className,
                'coverage_rules' => $dto->coverageRules,
                'is_active' => $dto->isActive,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.payer_plan.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'payer_id' => $plan->payer_id,
                    'payer_plan_id' => $plan->id,
                    'class_name' => $plan->class_name,
                    'is_active' => $plan->is_active,
                ],
            );

            return $plan->refresh();
        });
    }

    public function togglePlan(PayerPlan $plan, ?string $actorUserId = null): PayerPlan
    {
        return DB::transaction(function () use ($plan, $actorUserId): PayerPlan {
            $plan->forceFill([
                'is_active' => ! $plan->is_active,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.payer_plan.toggled',
                actorUserId: $actorUserId,
                metadata: [
                    'payer_id' => $plan->payer_id,
                    'payer_plan_id' => $plan->id,
                    'class_name' => $plan->class_name,
                    'is_active' => $plan->is_active,
                ],
            );

            return $plan->refresh();
        });
    }
}
