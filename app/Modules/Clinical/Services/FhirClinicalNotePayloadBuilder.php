<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Services;

use App\Modules\Clinical\Models\ClinicalNote;
use App\Shared\Support\TenantContext;

/**
 * Builds an HL7 FHIR R4 `Composition` resource (LOINC `11506-3` Progress note)
 * representing an integrated CPPT (SOAP) clinical note compliant with SATUSEHAT & SNARS.
 */
final class FhirClinicalNotePayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(ClinicalNote $note): array
    {
        $note->loadMissing([
            'encounter.patient',
            'author.roles',
            'profession',
            'verifiedByDpjp',
        ]);

        $orgId = TenantContext::tenant()?->satusehat_org_id ?: TenantContext::tenant()?->code ?: 'RS';
        $encounter = $note->encounter;
        $patient = $encounter?->patient;
        $authorName = $note->author?->name ?? 'Tenaga Medis';
        $professionName = $note->resolvedProfessionName();
        $isVerified = $note->verified_by_dpjp_id !== null;

        $attesters = [
            [
                'mode' => 'professional',
                'time' => ($note->signed_at ?? $note->created_at)?->toIso8601String() ?? now()->toIso8601String(),
                'party' => [
                    'reference' => 'Practitioner/'.$note->author_id,
                    'display' => "{$authorName} ({$professionName})",
                ],
            ],
        ];

        if ($isVerified) {
            $attesters[] = [
                'mode' => 'legal',
                'time' => ($note->verified_at ?? $note->updated_at)?->toIso8601String() ?? now()->toIso8601String(),
                'party' => [
                    'reference' => 'Practitioner/'.$note->verified_by_dpjp_id,
                    'display' => ($note->verifiedByDpjp?->name ?? 'DPJP').' (DPJP)',
                ],
            ];
        }

        return [
            'resourceType' => 'Composition',
            'id' => $note->id,
            'identifier' => [
                'system' => "http://sys-ids.kemkes.go.id/composition/{$orgId}",
                'value' => 'CPPT-'.$note->id,
            ],
            'status' => $isVerified ? 'final' : 'preliminary',
            'type' => [
                'coding' => [
                    [
                        'system' => 'http://loinc.org',
                        'code' => '11506-3',
                        'display' => 'Progress note',
                    ],
                ],
                'text' => 'CPPT — Catatan Perkembangan Pasien Terintegrasi (SOAP)',
            ],
            'category' => [
                [
                    'coding' => [
                        [
                            'system' => 'http://loinc.org',
                            'code' => 'LP173421-1',
                            'display' => 'Report',
                        ],
                    ],
                ],
            ],
            'subject' => [
                'reference' => 'Patient/'.($patient?->id ?? 'unknown'),
                'display' => $patient?->full_name ?? 'Pasien',
            ],
            'encounter' => [
                'reference' => 'Encounter/'.$note->encounter_id,
                'display' => $encounter?->encounter_number ?? $note->encounter_id,
            ],
            'date' => $note->created_at?->toIso8601String() ?? now()->toIso8601String(),
            'author' => [
                [
                    'reference' => 'Practitioner/'.$note->author_id,
                    'display' => "{$authorName} ({$professionName})",
                ],
            ],
            'title' => "CPPT (SOAP) — {$professionName}",
            'attester' => $attesters,
            'custodian' => [
                'reference' => "Organization/{$orgId}",
                'display' => TenantContext::tenant()?->name ?? 'Rumah Sakit',
            ],
            'section' => [
                $this->buildSection('Subjective', '61150-9', 'Subjective Narrative', $note->subjective),
                $this->buildSection('Objective', '61149-1', 'Objective Narrative', $note->objective ?: '-'),
                $this->buildSection('Assessment', '51848-0', 'Evaluation note', $note->assessment),
                $this->buildSection('Plan', '18776-5', 'Plan of care note', $note->plan),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSection(string $title, string $loincCode, string $loincDisplay, string $narrative): array
    {
        $escaped = htmlspecialchars($narrative, ENT_QUOTES | ENT_XML1, 'UTF-8');

        return [
            'title' => $title,
            'code' => [
                'coding' => [
                    [
                        'system' => 'http://loinc.org',
                        'code' => $loincCode,
                        'display' => $loincDisplay,
                    ],
                ],
            ],
            'text' => [
                'status' => 'generated',
                'div' => '<div xmlns="http://www.w3.org/1999/xhtml"><p>'.nl2br($escaped).'</p></div>',
            ],
        ];
    }
}
