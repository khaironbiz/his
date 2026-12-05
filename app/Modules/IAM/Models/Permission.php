<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models;

use App\Shared\Models\BaseGlobalModel;

/**
 * Global granular permission (`master.permissions`), format: `module.resource.action`.
 */
class Permission extends BaseGlobalModel
{
    protected $table = 'master.permissions';

    protected $fillable = ['name', 'module', 'description'];
}
