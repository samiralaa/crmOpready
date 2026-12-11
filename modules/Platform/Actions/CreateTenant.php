<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\Platform\Models\Tenant;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * Signs up a new company: central record + domain, its own database
 * (created, migrated and seeded by the TenantCreated pipeline), and the
 * first user as System Manager.
 */
class CreateTenant
{
    public function handle(
        string $id,
        string $name,
        string $domain,
        string $adminName,
        string $adminEmail,
        string $adminPassword,
        string $plan = 'starter',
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

        /** @var Tenant $tenant */
        $tenant = Tenant::query()->create([
            'id' => $id,
            'name' => $name,
            'plan' => $plan,
            'status' => Tenant::STATUS_ACTIVE,
        ]);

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
