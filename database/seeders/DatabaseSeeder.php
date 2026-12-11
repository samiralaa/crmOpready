<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\Platform\Actions\CreateTenant;
use Modules\Platform\Models\Tenant;

/**
 * Central seeder: a demo company for local development only.
 *
 *   php artisan migrate --seed
 *   open http://demo.localhost:8000  →  admin@demo.test / password
 */
class DatabaseSeeder extends Seeder
{
    public function run(CreateTenant $createTenant): void
    {
        if (! app()->environment('local') || Tenant::query()->whereKey('demo')->exists()) {
            return;
        }

        $tenant = $createTenant->handle(
            id: 'demo',
            name: 'شركة تجريبية',
            domain: 'demo.localhost',
            adminName: 'مدير النظام',
            adminEmail: 'admin@demo.test',
            adminPassword: 'password',
        );

        $tenant->run(function (): void {
            User::query()->create([
                'name' => 'مدير المبيعات',
                'email' => 'manager@demo.test',
                'password' => Hash::make('password'),
            ])->assignRole(Roles::SALES_MANAGER);

            User::query()->create([
                'name' => 'مندوب مبيعات',
                'email' => 'sales@demo.test',
                'password' => Hash::make('password'),
            ])->assignRole(Roles::SALES_USER);

            $this->call(DemoDataSeeder::class);
        });
    }
}
