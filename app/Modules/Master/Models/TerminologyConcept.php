<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Shared\Models\BaseGlobalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TerminologyConcept extends BaseGlobalModel
{
    protected $table = 'master.terminology_concepts';

    protected $fillable = [
        'code_system_id',
        'code',
        'display',
        'definition',
        'parent_code',
        'attributes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<CodeSystem, $this>
     */
    public function codeSystem(): BelongsTo
    {
        return $this->belongsTo(CodeSystem::class, 'code_system_id');
    }
}
