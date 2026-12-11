<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;

it('keeps every company in its own database', function () {
    $managerA = $this->userWithRole(Roles::SALES_MANAGER, ['email' => 'same@company.test']);

    $this->actingAs($managerA)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), ['full_name' => 'عميل الشركة أ', 'status' => 'new'])
        ->assertCreated();

    expect(DB::table('crm_leads')->count())->toBe(1);

    // A second company: same email is a different user in a different database.
    $tenantB = $this->createTenant();
    $domainB = (string) $tenantB->domains()->value('domain');

    tenancy()->initialize($tenantB);

    expect(DB::table('crm_leads')->count())->toBe(0)
        ->and(User::query()->where('email', 'same@company.test')->exists())->toBeFalse();

    $managerB = $this->userWithRole(Roles::SALES_MANAGER, ['email' => 'same@company.test']);

    $this->actingAs($managerB)
        ->getJson($this->tenantUrl('api/v1/resource/lead', $domainB))
        ->assertOk()
        ->assertJsonPath('meta.total', 0);

    tenancy()->initialize($this->tenant);

    expect(DB::table('crm_leads')->count())->toBe(1);
});

it('numbers documents per company', function () {
    $manager = $this->userWithRole(Roles::SALES_MANAGER);
    $year = now()->format('Y');

    $this->actingAs($manager)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), ['full_name' => 'أ', 'status' => 'new'])
        ->assertJsonPath('data.number', "LEAD-{$year}-00001");

    $tenantB = $this->createTenant();
    tenancy()->initialize($tenantB);
    $managerB = $this->userWithRole(Roles::SALES_MANAGER);

    $this->actingAs($managerB)
        ->postJson($this->tenantUrl('api/v1/resource/lead', (string) $tenantB->domains()->value('domain')), ['full_name' => 'ب', 'status' => 'new'])
        ->assertJsonPath('data.number', "LEAD-{$year}-00001");
});

it('blocks tenant routes on central domains', function () {
    tenancy()->end();

    $this->get('http://localhost/login')->assertNotFound();
    $this->get('http://localhost/')->assertOk()->assertJsonPath('app', config('app.name'));
});
