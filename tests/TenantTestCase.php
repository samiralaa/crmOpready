<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\Platform\Models\Tenant;

/**
 * Tests that run inside a real tenant: a fresh tenant database is created
 * (and dropped afterwards) for every test, exactly like production sign-up.
 * Needs PostgreSQL with a user that has CREATEDB (see README).
 */
abstract class TenantTestCase extends TestCase
{
    private static bool $centralMigrated = false;

    public Tenant $tenant;

    protected string $domain;

    /** @var list<Tenant> */
    private array $createdTenants = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! self::$centralMigrated) {
            Artisan::call('migrate:fresh', ['--force' => true]);
            self::$centralMigrated = true;
        }

        $this->tenant = $this->createTenant();
        $this->domain = (string) $this->tenant->domains()->value('domain');

        tenancy()->initialize($this->tenant);
    }

    protected function tearDown(): void
    {
        tenancy()->end();

        foreach ($this->createdTenants as $tenant) {
            $tenant->delete();
        }

        parent::tearDown();
    }

    protected function createTenant(): Tenant
    {
        $id = 't'.Str::lower(Str::random(12));

        /** @var Tenant $tenant */
        $tenant = Tenant::query()->create(['id' => $id, 'name' => "Company {$id}"]);
        $tenant->domains()->create(['domain' => "{$id}.localhost"]);

        $this->createdTenants[] = $tenant;

        return $tenant;
    }

    protected function userWithRole(string $role, array $attributes = []): User
    {
        return User::factory()->role($role)->create($attributes);
    }

    protected function tenantUrl(string $path, ?string $domain = null): string
    {
        return 'http://'.($domain ?? $this->domain).'/'.ltrim($path, '/');
    }
}
