<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends BaseTenantModel
{
    protected $table = 'billing.invoices';

    protected $fillable = [
        'tenant_id', 'encounter_id', 'patient_id', 'payer_id', 'invoice_number',
        'subtotal', 'discount', 'tax', 'total', 'paid_amount', 'status',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'float',
            'discount' => 'float',
            'tax' => 'float',
            'total' => 'float',
            'paid_amount' => 'float',
        ];
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'invoice_id');
    }
}
