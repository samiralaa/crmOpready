<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\Platform\Models\Tenant;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Stancl\Tenancy\Jobs\SeedDatabase;

/**
 * Signs up a new company: central record + domain, its own database
 * (created, migrated and seeded by the TenantCreated pipeline), and the
 * first user as System Manager.
 *
 * On shared hosting the app can't create databases, so $database can name
 * one made in the hosting panel (database, username, password, and
 * optionally host/port); it is used as is, then migrated and seeded here.
 */
class CreateTenant
{
    /**
     * @param  array{database?: string, username?: string, password?: string, host?: string, port?: string|int}|null  $database
     */
    public function handle(
        string $id,
        string $name,
        string $domain,
        string $adminName,
        string $adminEmail,
        string $adminPassword,
        string $plan = 'starter',
        ?array $database = null,
    ): Tenant {
        if (! preg_match('/^[a-z][a-z0-9_]{2,30}$/', $id)) {
            throw ValidationException::withMessages([
                'id' => 'Tenant id must be 3-31 lowercase letters, digits or underscores, starting with a letter.',
            ]);
        }

        if (Tenant::query()->whereKey($id)->exists() || Domain::query()->where('domain', $domain)->exists()) {
            throw ValidationException::withMessages([
                'id' => 'A company with this id or domain already exists.',
            ]);
        }

        $attributes = [
            'id' => $id,
            'name' => $name,
            'plan' => $plan,
            'status' => Tenant::STATUS_ACTIVE,
        ];

        if ($database !== null) {
            $attributes['tenancy_create_database'] = false;

            foreach (['database' => 'db_name', 'username' => 'db_username', 'password' => 'db_password', 'host' => 'db_host', 'port' => 'db_port'] as $key => $internal) {
                if (isset($database[$key]) && $database[$key] !== '') {
                    $attributes['tenancy_'.$internal] = (string) $database[$key];
                }
            }
        }

        /** @var Tenant $tenant */
        $tenant = Tenant::query()->create($attributes);

        if ($database !== null) {
            // Skipping the database creation also ends the TenantCreated
            // pipeline, so its migrate and seed steps run here.
            app()->call([new MigrateDatabase($tenant), 'handle']);
            app()->call([new SeedDatabase($tenant), 'handle']);
        }

        $tenant->domains()->create(['domain' => $domain]);

        $tenant->run(function () use ($adminName, $adminEmail, $adminPassword): void {
            $admin = User::query()->create([
                'name' => $adminName,
                'email' => $adminEmail,
                'password' => Hash::make($adminPassword),
            ]);

            $admin->assignRole(Roles::SYSTEM_MANAGER);
        });

        return $tenant;
    }
}
