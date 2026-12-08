<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Contracts\DocumentSequenceGeneratorInterface;
use App\Modules\Master\Domain\DTOs\SaveDocumentSequenceDto;
use App\Modules\Master\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DocumentSequenceService implements DocumentSequenceGeneratorInterface
{
    public function __construct(
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function create(SaveDocumentSequenceDto $dto, ?string $actorUserId = null): DocumentSequence
    {
        return DB::transaction(function () use ($dto, $actorUserId): DocumentSequence {
            /** @var DocumentSequence $sequence */
            $sequence = DocumentSequence::query()->create([
                'doc_type' => strtoupper($dto->docType),
                'year' => $dto->year,
                'month' => $dto->month,
                'prefix' => mb_substr($dto->prefix, 0, 24),
                'last_number' => $dto->lastNumber,
            ]);

            $this->auditLogger->log(
                eventType: 'master.document_sequence.created',
                actorUserId: $actorUserId,
                metadata: [
                    'document_sequence_id' => $sequence->id,
                    'doc_type' => $sequence->doc_type,
                    'year' => $sequence->year,
                    'month' => $sequence->month,
                    'prefix' => $sequence->prefix,
                    'last_number' => $sequence->last_number,
                ],
            );

            return $sequence;
        });
    }

    /**
     * @throws ValidationException
     */
    public function update(
        DocumentSequence $sequence,
        SaveDocumentSequenceDto $dto,
        ?string $actorUserId = null,
    ): DocumentSequence {
        return DB::transaction(function () use ($sequence, $dto, $actorUserId): DocumentSequence {
            /** @var DocumentSequence $locked */
            $locked = DocumentSequence::query()
                ->whereKey($sequence->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($dto->lastNumber < $locked->last_number && ! $dto->forceCounterOverride) {
                throw ValidationException::withMessages([
                    'last_number' => sprintf(
                        'Counter terakhir (%d) lebih kecil dari nilai saat ini (%d). Centang konfirmasi penurunan counter jika Anda yakin ingin menurunkan nomor urut (berisiko duplikasi nomor dokumen).',
                        $dto->lastNumber,
                        $locked->last_number,
                    ),
                ]);
            }

            $before = [
                'doc_type' => $locked->doc_type,
                'year' => $locked->year,
                'month' => $locked->month,
                'prefix' => $locked->prefix,
                'last_number' => $locked->last_number,
            ];

            $locked->forceFill([
                'doc_type' => strtoupper($dto->docType),
                'year' => $dto->year,
                'month' => $dto->month,
                'prefix' => mb_substr($dto->prefix, 0, 24),
                'last_number' => $dto->lastNumber,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.document_sequence.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'document_sequence_id' => $locked->id,
                    'before' => $before,
                    'after' => [
                        'doc_type' => $locked->doc_type,
                        'year' => $locked->year,
                        'month' => $locked->month,
                        'prefix' => $locked->prefix,
                        'last_number' => $locked->last_number,
                    ],
                    'counter_overridden' => $dto->lastNumber < $before['last_number'],
                ],
            );

            return $locked->refresh();
        });
    }

    /**
     * @throws ValidationException
     */
    public function delete(DocumentSequence $sequence, ?string $actorUserId = null): void
    {
        DB::transaction(function () use ($sequence, $actorUserId): void {
            /** @var DocumentSequence $locked */
            $locked = DocumentSequence::query()
                ->whereKey($sequence->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->last_number > 0) {
                throw ValidationException::withMessages([
                    'document_sequence' => sprintf(
                        'Sequence %s (%s) tidak dapat dihapus karena sudah menerbitkan %d nomor dokumen. Ubah prefix atau buat periode baru sebagai gantinya.',
                        $locked->doc_type,
                        $locked->periodLabel(),
                        $locked->last_number,
                    ),
                ]);
            }

            $metadata = [
                'document_sequence_id' => $locked->id,
                'doc_type' => $locked->doc_type,
                'year' => $locked->year,
                'month' => $locked->month,
                'prefix' => $locked->prefix,
                'last_number' => $locked->last_number,
            ];

            $locked->delete();

            $this->auditLogger->log(
                eventType: 'master.document_sequence.deleted',
                actorUserId: $actorUserId,
                metadata: $metadata,
            );
        });
    }

    public function next(
        string $docType,
        string $defaultPrefix = '',
        int $padding = 4,
        ?int $year = null,
        ?int $month = null,
    ): string {
        $result = $this->nextNumber($docType, $defaultPrefix, $year, $month);

        return $result['prefix'].str_pad((string) $result['number'], $padding, '0', STR_PAD_LEFT);
    }

    public function nextNumber(
        string $docType,
        string $defaultPrefix = '',
        ?int $year = null,
        ?int $month = null,
    ): array {
        $now = now();
        $resolvedYear = $year ?? (int) $now->format('Y');
        $resolvedMonth = $month ?? (int) $now->format('n');
        $normalizedDocType = strtoupper(trim($docType));

        $callback = static function () use ($normalizedDocType, $defaultPrefix, $resolvedYear, $resolvedMonth): array {
            /** @var DocumentSequence|null $existing */
            $existing = DocumentSequence::query()
                ->where('doc_type', $normalizedDocType)
                ->where('year', $resolvedYear)
                ->where('month', $resolvedMonth)
                ->lockForUpdate()
                ->first();

            if ($existing === null) {
                $nextNumber = 1;
                $storedPrefix = mb_substr($defaultPrefix, 0, 24);

                DocumentSequence::query()->create([
                    'doc_type' => $normalizedDocType,
                    'year' => $resolvedYear,
                    'month' => $resolvedMonth,
                    'prefix' => $storedPrefix,
                    'last_number' => $nextNumber,
                ]);

                $resolvedPrefix = $storedPrefix !== '' ? $storedPrefix : $defaultPrefix;
            } else {
                $nextNumber = $existing->last_number + 1;
                $existing->forceFill([
                    'last_number' => $nextNumber,
                ])->save();

                $resolvedPrefix = $existing->prefix !== '' ? $existing->prefix : $defaultPrefix;
            }

            return [
                'number' => $nextNumber,
                'prefix' => $resolvedPrefix,
                'year' => $resolvedYear,
                'month' => $resolvedMonth,
            ];
        };

        if (DB::transactionLevel() > 0) {
            return $callback();
        }

        return DB::transaction($callback);
    }
}
