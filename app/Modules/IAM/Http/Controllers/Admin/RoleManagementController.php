<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\IAM\Models\Role;
use Illuminate\View\View;

final class RoleManagementController extends Controller
{
    public function index(): View
    {
        return view('iam::admin.roles.index', [
            'roles' => Role::query()->with('permissions')->orderBy('name')->get(),
        ]);
    }
}
