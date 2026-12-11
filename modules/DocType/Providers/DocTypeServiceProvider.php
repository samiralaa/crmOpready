<?php

declare(strict_types=1);

namespace Modules\DocType\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Core\Support\Roles;
use Modules\Core\Support\Workspace;
use Modules\DocType\Console\MakeDocTypeMigrationCommand;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Support\RecordActions;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;

class DocTypeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One registry per process. Modules add their DocTypes/*.json folders
        // to it from their own service providers.
        $this->app->singleton(DocTypeRegistry::class);
        $this->app->singleton(RecordActions::class);
    }

    public function boot(Workspace $workspace): void
    {
        $workspace->addLink('settings', ['ar' => 'تخصيص الحقول', 'en' => 'Customize fields'], '/app/settings/customize', Roles::SYSTEM_MANAGER);

        // A worker may serve many tenants: never reuse one tenant's layer for another.
        Event::listen(TenancyInitialized::class, fn () => $this->app->make(DocTypeRegistry::class)->flushTenantLayer());
        Event::listen(TenancyEnded::class, fn () => $this->app->make(DocTypeRegistry::class)->flushTenantLayer());

        if ($this->app->runningInConsole()) {
            $this->commands([
                MakeDocTypeMigrationCommand::class,
            ]);
        }
    }
}
