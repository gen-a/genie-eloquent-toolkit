<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit;

use Illuminate\Support\ServiceProvider as LaravelServiceProvider;

class ServiceProvider extends LaravelServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/package.php',
            'eloquent-toolkit'
        );
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/package.php'
                    => config_path('eloquent-toolkit.php'),
            ], 'eloquent-toolkit-config');
        }
    }
}
