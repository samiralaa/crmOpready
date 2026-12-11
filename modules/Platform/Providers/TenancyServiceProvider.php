<?php

declare(strict_types=1);

namespace Modules\Platform\Providers;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;
use Stancl\Tenancy\Listeners;
use Stancl\Tenancy\Middleware;

/**
 * Wires stancl/tenancy: what happens when a tenant is created or deleted,
 * and how the app switches to and from a tenant's context.
 */
class TenancyServiceProvider extends ServiceProvider
{
    /**
     * @return array<class-string, list<mixed>>
     */
    public function events(): array
    {
        return [
            // Create the tenant database, run tenant migrations, seed defaults.
            // Synchronous for now; move to the queue (shouldBeQueued(true))
            // once sign-up is self-service.
            Events\TenantCreated::class => [
                JobPipeline::make([
                    Jobs\CreateDatabase::class,
                    Jobs\MigrateDatabase::class,
                    Jobs\SeedDatabase::class,
                ])->send(fn (Events\TenantCreated $event) => $event->tenant)
                    ->shouldBeQueued(false),
            ],

            Events\TenantDeleted::class => [
                JobPipeline::make([
                    Jobs\DeleteDatabase::class,
                ])->send(fn (Events\TenantDeleted $event) => $event->tenant)
                    ->shouldBeQueued(false),
            ],

            Events\TenancyInitialized::class => [
                Listeners\BootstrapTenancy::class,
            ],

            Events\TenancyEnded::class => [
                Listeners\RevertToCentralContext::class,
            ],
        ];
    }

    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->bootEvents();
        $this->scopePermissionCacheToTenant();
        $this->mapRoutes();
        $this->makeTenancyMiddlewareHighestPriority();
    }

    protected function bootEvents(): void
    {
        foreach ($this->events() as $event => $listeners) {
            foreach ($listeners as $listener) {
                if ($listener instanceof JobPipeline) {
                    $listener = $listener->toListener();
                }

                Event::listen($event, $listener);
            }
        }
    }

    /**
     * spatie/laravel-permission caches roles and permissions under one key.
     * Give every tenant its own key so one company never reads another's roles.
     */
    protected function scopePermissionCacheToTenant(): void
    {
        Event::listen(Events\TenancyBootstrapped::class, function (Events\TenancyBootstrapped $event): void {
            $registrar = $this->app->make(PermissionRegistrar::class);
            $registrar->cacheKey = 'spatie.permission.cache.tenant.'.$event->tenancy->tenant?->getTenantKey();
            $registrar->clearPermissionsCollection();
        });

        Event::listen(Events\RevertedToCentralContext::class, function (): void {
            $registrar = $this->app->make(PermissionRegistrar::class);
            $registrar->cacheKey = 'spatie.permission.cache';
            $registrar->clearPermissionsCollection();
        });
    }

    protected function mapRoutes(): void
    {
        // Registered after the app's own routes, so the domain-bound central
        // routes are matched first on central domains.
        $this->app->booted(function (): void {
            if (file_exists(base_path('routes/tenant.php'))) {
                Route::group([], base_path('routes/tenant.php'));
            }
        });
    }

    protected function makeTenancyMiddlewareHighestPriority(): void
    {
        $tenancyMiddleware = [
            // Even higher priority than the initialization middleware
            Middleware\PreventAccessFromCentralDomains::class,

            Middleware\InitializeTenancyByDomain::class,
            Middleware\InitializeTenancyBySubdomain::class,
            Middleware\InitializeTenancyByDomainOrSubdomain::class,
            Middleware\InitializeTenancyByPath::class,
            Middleware\InitializeTenancyByRequestData::class,
        ];

        /** @var \Illuminate\Foundation\Http\Kernel $kernel */
        $kernel = $this->app->make(Kernel::class);

        foreach (array_reverse($tenancyMiddleware) as $middleware) {
            $kernel->prependToMiddlewarePriority($middleware);
        }
    }
}
