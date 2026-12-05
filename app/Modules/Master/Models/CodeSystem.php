<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Shared\Models\BaseGlobalModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CodeSystem extends BaseGlobalModel
{
    protected $table = 'master.code_systems';

    protected $fillable = ['code', 'uri', 'name', 'description'];

    /**
     * @return HasMany<TerminologyConcept, $this>
     */
    public function concepts(): HasMany
    {
        return $this->hasMany(TerminologyConcept::class, 'code_system_id');
    }
}
