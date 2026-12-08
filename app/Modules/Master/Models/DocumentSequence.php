<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Shared\Models\BaseTenantModel;

class DocumentSequence extends BaseTenantModel
{
    /** @var array<string, array{label: string, default_prefix: string, padding: int}> */
    public const STANDARD_DOC_TYPES = [
        'MRN' => [
            'label' => 'Nomor Rekam Medis (RM)',
            'default_prefix' => 'RM',
            'padding' => 6,
        ],
        'ENC_RJ' => [
            'label' => 'Kunjungan Rawat Jalan',
            'default_prefix' => 'ENC-RJ-',
            'padding' => 4,
        ],
        'ENC_IGD' => [
            'label' => 'Kunjungan IGD',
            'default_prefix' => 'ENC-IGD-',
            'padding' => 4,
        ],
        'ENC_RI' => [
            'label' => 'Kunjungan Rawat Inap',
            'default_prefix' => 'ENC-RI-',
            'padding' => 4,
        ],
        'SEP' => [
            'label' => 'Surat Eligibilitas Peserta (BPJS)',
            'default_prefix' => 'SEP-',
            'padding' => 4,
        ],
        'RX' => [
            'label' => 'Resep Farmasi',
            'default_prefix' => 'RX-',
            'padding' => 4,
        ],
        'INV' => [
            'label' => 'Faktur / Invoice Kasir',
            'default_prefix' => 'INV-',
            'padding' => 4,
        ],
        'JRN' => [
            'label' => 'Jurnal Akuntansi',
            'default_prefix' => 'JRN-',
            'padding' => 4,
        ],
        'PR' => [
            'label' => 'Usulan Pembelian (PR)',
            'default_prefix' => 'PR-',
            'padding' => 4,
        ],
        'PO' => [
            'label' => 'Order Pembelian (PO/SP)',
            'default_prefix' => 'PO-',
            'padding' => 4,
        ],
        'GRN' => [
            'label' => 'Penerimaan Barang (GRN)',
            'default_prefix' => 'GRN-',
            'padding' => 4,
        ],
    ];

    protected $table = 'master.document_sequences';

    protected $fillable = [
        'tenant_id',
        'doc_type',
        'year',
        'month',
        'prefix',
        'last_number',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'last_number' => 'integer',
        ];
    }

    public function docTypeLabel(): string
    {
        $catalog = self::STANDARD_DOC_TYPES[$this->doc_type] ?? null;
        if ($catalog !== null) {
            return $catalog['label'];
        }

        if (str_starts_with($this->doc_type, 'Q_')) {
            return 'Antrean Layanan / Poli';
        }

        return 'Dokumen Kustom';
    }

    public function periodLabel(): string
    {
        if ($this->month === 0) {
            return sprintf('%04d (Tahunan)', $this->year);
        }

        return sprintf('%04d-%02d', $this->year, $this->month);
    }

    public function previewNextNumber(): string
    {
        $next = $this->last_number + 1;

        if ($this->doc_type === 'MRN') {
            $prefix = $this->prefix !== '' ? $this->prefix : 'RM';

            return sprintf('%s-%04d%02d-%06d', $prefix, $this->year, $this->month, $next);
        }

        $padding = self::STANDARD_DOC_TYPES[$this->doc_type]['padding'] ?? (str_starts_with($this->doc_type, 'Q_') ? 3 : 4);
        $prefix = $this->prefix !== '' ? $this->prefix : ($this->doc_type.'-');

        return $prefix.str_pad((string) $next, $padding, '0', STR_PAD_LEFT);
    }
}
