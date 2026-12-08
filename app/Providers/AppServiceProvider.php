<?php

namespace App\Providers;

use App\Support\Tenancy\TenantCache;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One school per request: the middleware writes, everything else reads.
        $this->app->singleton(TenantContext::class);

        // Tenant-scoped cache: keys are namespaced by the active school.
        $this->app->singleton(TenantCache::class, function ($app) {
            return new TenantCache($app['cache.store'], $app->make(TenantContext::class));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
