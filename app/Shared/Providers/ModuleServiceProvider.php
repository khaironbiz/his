<?php

declare(strict_types=1);

namespace App\Shared\Providers;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Auto-registers routes, migrations, and Blade view namespaces for every
 * isolated domain module under `app/Modules/<ModuleName>/`.
 *
 * View namespace convention: lowercase module name, e.g.:
 *   `view('pharmacy::apoteker.dispense.index')`
 */
final class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $modulesPath = app_path('Modules');

        if (! File::isDirectory($modulesPath)) {
            return;
        }

        foreach (File::directories($modulesPath) as $moduleDir) {
            $moduleName = basename($moduleDir);
            $namespace = Str::lower($moduleName);

            $this->registerViews($moduleDir, $namespace);
            $this->registerMigrations($moduleDir);
            $this->registerRoutes($moduleDir);
        }
    }

    private function registerViews(string $moduleDir, string $namespace): void
    {
        $viewsPath = $moduleDir.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'views';

        if (File::isDirectory($viewsPath)) {
            $this->loadViewsFrom($viewsPath, $namespace);
        }
    }

    private function registerMigrations(string $moduleDir): void
    {
        $migrationsPath = $moduleDir.DIRECTORY_SEPARATOR.'Database'.DIRECTORY_SEPARATOR.'Migrations';

        if (File::isDirectory($migrationsPath)) {
            $this->loadMigrationsFrom($migrationsPath);
        }
    }

    private function registerRoutes(string $moduleDir): void
    {
        $webRoutes = $moduleDir.DIRECTORY_SEPARATOR.'Routes'.DIRECTORY_SEPARATOR.'web.php';
        if (File::isFile($webRoutes)) {
            Route::middleware('web')->group($webRoutes);
        }

        $apiRoutes = $moduleDir.DIRECTORY_SEPARATOR.'Routes'.DIRECTORY_SEPARATOR.'api.php';
        if (File::isFile($apiRoutes)) {
            Route::middleware('api')->prefix('api')->group($apiRoutes);
        }
    }
}
