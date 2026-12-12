<?php

declare(strict_types=1);

namespace Modules\Platform\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Platform\Console\CreateTenantCommand;
use Modules\Platform\Console\InstallCommand;

class PlatformServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Central database tables. Tenant tables are in database/migrations/tenant
        // and run through `php artisan tenants:migrate`.
        $this->loadMigrationsFrom(database_path('migrations/central'));

        if ($this->app->runningInConsole()) {
            $this->commands([
                CreateTenantCommand::class,
                InstallCommand::class,
            ]);
        }
    }
}
