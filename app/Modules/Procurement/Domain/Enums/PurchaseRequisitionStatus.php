<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Enums;

enum PurchaseRequisitionStatus: string
{
    case DRAFT = 'draft';
    case SUBMITTED = 'submitted';
    case APPROVED = 'approved';
    case PARTIALLY_ORDERED = 'partially_ordered';
    case ORDERED = 'ordered';
    case REJECTED = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::SUBMITTED => 'Menunggu Review Pengadaan',
            self::APPROVED => 'Disetujui Pengadaan',
            self::PARTIALLY_ORDERED => 'Sebagian Dibuat PO',
            self::ORDERED => 'Sudah Dibuat PO',
            self::REJECTED => 'Ditolak',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
