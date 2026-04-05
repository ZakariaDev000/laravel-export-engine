<?php

declare(strict_types=1);

namespace ZakariaDev\ExportEngine;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ZakariaDev\ExportEngine\Http\Controllers\ExportController;

class ExportEngineServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/export-engine.php', 'export-engine');

        $this->app->bind(ExportBuilder::class, fn () => new ExportBuilder());
    }

    public function boot(): void
    {
        // Publish config
        $this->publishes([
            __DIR__ . '/../config/export-engine.php' => config_path('export-engine.php'),
        ], 'export-engine-config');

        // Publish views
        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/export-engine'),
        ], 'export-engine-views');

        // Load views
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'export-engine');

        // Register API route if enabled
        if (config('export-engine.api.enabled', false)) {
            $this->registerRoutes();
        }
    }

    private function registerRoutes(): void
    {
        Route::group([
            'prefix' => config('export-engine.api.prefix', 'api/export'),
            'middleware' => config('export-engine.api.middleware', ['api', 'auth:sanctum']),
        ], function () {
            Route::get('{model}', ExportController::class)->name('export-engine.export');
        });
    }
}
