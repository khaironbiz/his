<?php

use App\Modules\IAM\Http\Middleware\EnforceIdleTimeout;
use App\Modules\IAM\Http\Middleware\RequirePermission;
use App\Modules\IAM\Http\Middleware\RequireRole;
use App\Shared\Middleware\EnsureValidLicense;
use App\Shared\Middleware\SetTenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => SetTenantContext::class,
            'role' => RequireRole::class,
            'permission' => RequirePermission::class,
            'idle.timeout' => EnforceIdleTimeout::class,
            'license' => EnsureValidLicense::class,
        ]);

        // Prepend SetTenantContext BEFORE StartSession, Authenticate, and SubstituteBindings
        // so Auth::user() and route-model binding ALWAYS run inside active tenant RLS.
        $middleware->prependToGroup('web', SetTenantContext::class);
        $middleware->appendToGroup('web', EnforceIdleTimeout::class);
        $middleware->appendToGroup('web', EnsureValidLicense::class);
        $middleware->prependToGroup('api', SetTenantContext::class);

        $middleware->prependToPriorityList(
            StartSession::class,
            SetTenantContext::class,
        );

        $middleware->redirectGuestsTo(fn () => route('auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
