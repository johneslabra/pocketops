<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\PlatformDriver;
use App\Services\Platform\DriverFactory;
use Illuminate\Support\ServiceProvider;

class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DriverFactory::class);

        // Resolved once per request: which() memoises PATH lookups, and the
        // capability probes it performs are not free.
        $this->app->singleton(PlatformDriver::class, function ($app) {
            return $app->make(DriverFactory::class)
                ->make((string) config('pocketops.driver', 'auto'));
        });
    }

    public function boot(): void
    {
        foreach ([
            config('pocketops.processes.run_path'),
            config('pocketops.processes.log_path'),
        ] as $path) {
            if (is_string($path) && ! is_dir($path)) {
                @mkdir($path, 0700, true);
            }
        }
    }
}
