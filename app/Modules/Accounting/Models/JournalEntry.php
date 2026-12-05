<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends BaseTenantModel
{
    protected $table = 'accounting.journal_entries';

    protected $fillable = [
        'tenant_id', 'fiscal_period_id', 'journal_number', 'entry_date',
        'source_module', 'source_id', 'description', 'status',
    ];

    protected function casts(): array
    {
        return ['entry_date' => 'date'];
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'journal_entry_id');
    }
}
