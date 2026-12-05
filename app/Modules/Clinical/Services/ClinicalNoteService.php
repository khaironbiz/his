<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Services;

use App\Modules\Clinical\Domain\DTOs\CreateSoapNoteDto;
use App\Modules\Clinical\Models\ClinicalNote;
use Illuminate\Support\Facades\DB;

final class ClinicalNoteService
{
    public function createSoap(CreateSoapNoteDto $dto): ClinicalNote
    {
        return DB::transaction(function () use ($dto): ClinicalNote {
            /** @var ClinicalNote $note */
            $note = ClinicalNote::query()->create([
                'encounter_id' => $dto->encounterId,
                'author_id' => $dto->authorId,
                'subjective' => $dto->subjective,
                'objective' => $dto->objective,
                'assessment' => $dto->assessment,
                'plan' => $dto->plan,
                'signed_at' => now(),
                'verified_by_dpjp_id' => $dto->verifyAsDpjp ? $dto->authorId : null,
                'verified_at' => $dto->verifyAsDpjp ? now() : null,
            ]);

            $note->recordProvenance(
                activityCode: 'CREATE_SOAP_NOTE',
                reason: 'CPPT SOAP',
                agentId: $dto->authorId,
            );

            return $note;
        });
    }

    /**
     * Verify an unverified CPPT SOAP note as DPJP (`status` transitions from `preliminary` to `final`).
     */
    public function verifyByDpjp(ClinicalNote $note, string $dpjpUserId): ClinicalNote
    {
        if ($note->verified_by_dpjp_id !== null) {
            return $note;
        }

        return DB::transaction(function () use ($note, $dpjpUserId): ClinicalNote {
            $note->forceFill([
                'verified_by_dpjp_id' => $dpjpUserId,
                'verified_at' => now(),
            ])->save();

            $note->recordProvenance(
                activityCode: 'VERIFY_SOAP_DPJP',
                reason: 'Verifikasi DPJP CPPT SOAP',
                agentId: $dpjpUserId,
            );

            return $note->refresh();
        });
    }
}
