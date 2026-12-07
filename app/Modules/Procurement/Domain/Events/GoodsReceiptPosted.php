<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Events;

/**
 * Event domain ketika penerimaan barang (GRN) selesai diposting secara ACID.
 * Dapat didengarkan oleh modul Accounting untuk pencatatan Hutang Usaha (AP) & Jurnal Persediaan.
 */
final readonly class GoodsReceiptPosted
{
    public function __construct(
        public string $goodsReceiptId,
        public string $grnNumber,
        public string $vendorId,
        public string $warehouseId,
        public ?string $purchaseOrderId,
        public ?string $vendorInvoiceNumber,
        public float $totalCost,
        public int $paymentTermDays,
        public string $actorId,
    ) {}
}
