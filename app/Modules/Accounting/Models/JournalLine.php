<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalLine extends BaseTenantModel
{
    protected $table = 'accounting.journal_lines';

    protected $fillable = ['tenant_id', 'journal_entry_id', 'account_id', 'cost_center_id', 'debit', 'credit', 'description'];

    protected function casts(): array
    {
        return ['debit' => 'float', 'credit' => 'float'];
    }

    /**
     * @return BelongsTo<ChartOfAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }
}
