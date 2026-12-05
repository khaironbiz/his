<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Shared\Models\BaseTenantModel;

class Profession extends BaseTenantModel
{
    protected $table = 'master.professions';

    protected $fillable = ['tenant_id', 'code', 'name', 'is_clinical'];

    protected function casts(): array
    {
        return ['is_clinical' => 'boolean'];
    }
}
