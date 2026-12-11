<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Core\Support\Roles;
use Modules\DocType\Events\StatusChanged;
use Modules\DocType\Registry\DocTypeRegistry;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->salesUser = $this->userWithRole(Roles::SALES_USER);
    $this->otherSalesUser = $this->userWithRole(Roles::SALES_USER);
    $this->manager = $this->userWithRole(Roles::SALES_MANAGER);
});

function leadPayload(array $overrides = []): array
{
    return array_merge([
        'full_name' => 'أحمد سمير',
        'mobile' => '+201001234567',
        'email' => 'ahmed@example.com',
        'source' => 'whatsapp',
    ], $overrides);
}

it('creates a lead with a number, default status and the creator as owner', function () {
    $response = $this->actingAs($this->salesUser)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload())
        ->assertCreated();

    $year = now()->format('Y');

    expect($response->json('data.number'))->toBe("LEAD-{$year}-00001")
        ->and($response->json('data.title'))->toBe('أحمد سمير')
        ->and($response->json('data.values.status'))->toBe('new')
        ->and($response->json('data.values.owner_id'))->toBe($this->salesUser->id);

    $this->actingAs($this->salesUser)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload(['mobile' => '+201001234568']))
        ->assertCreated()
        ->assertJsonPath('data.number', "LEAD-{$year}-00002");
});

it('validates input with Arabic messages', function () {
    $this->actingAs($this->salesUser)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), ['status' => 'won', 'email' => 'not-an-email'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['full_name', 'status', 'email'])
        ->assertJsonPath('errors.full_name.0', 'حقل الاسم مطلوب.');
});

it('rejects a duplicate mobile number', function () {
    $this->actingAs($this->salesUser)->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload())->assertCreated();

    $this->actingAs($this->manager)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload(['full_name' => 'شخص تاني']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['mobile']);
});

it('shows sales users only their own leads and managers all of them', function () {
    $this->actingAs($this->salesUser)->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload())->assertCreated();
    $this->actingAs($this->otherSalesUser)->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload(['mobile' => '+201009999999']))->assertCreated();

    $this->actingAs($this->salesUser)->getJson($this->tenantUrl('api/v1/resource/lead'))
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->actingAs($this->manager)->getJson($this->tenantUrl('api/v1/resource/lead'))
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});

it('does not let a sales user open, change or delete someone else\'s lead', function () {
    $id = $this->actingAs($this->otherSalesUser)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload())
        ->json('data.id');

    $this->actingAs($this->salesUser)->getJson($this->tenantUrl("api/v1/resource/lead/{$id}"))->assertNotFound();
    $this->actingAs($this->salesUser)->putJson($this->tenantUrl("api/v1/resource/lead/{$id}"), ['full_name' => 'x'])->assertNotFound();
    $this->actingAs($this->otherSalesUser)->deleteJson($this->tenantUrl("api/v1/resource/lead/{$id}"))->assertForbidden();
    $this->actingAs($this->manager)->deleteJson($this->tenantUrl("api/v1/resource/lead/{$id}"))->assertNoContent();
});

it('does not let a sales user hand a lead to someone else', function () {
    $this->actingAs($this->salesUser)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload(['owner_id' => $this->otherSalesUser->id]))
        ->assertCreated()
        ->assertJsonPath('data.values.owner_id', $this->salesUser->id);

    $this->actingAs($this->manager)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload(['mobile' => '+201007777777', 'owner_id' => $this->otherSalesUser->id]))
        ->assertCreated()
        ->assertJsonPath('data.values.owner_id', $this->otherSalesUser->id);
});

it('searches, filters and sorts', function () {
    foreach ([['منى', '+201000000001', 'website'], ['كريم', '+201000000002', 'whatsapp'], ['منة', '+201000000003', 'whatsapp']] as [$name, $mobile, $source]) {
        $this->actingAs($this->manager)->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload(['full_name' => $name, 'mobile' => $mobile, 'source' => $source]))->assertCreated();
    }

    $this->actingAs($this->manager)->getJson($this->tenantUrl('api/v1/resource/lead?q='.urlencode('من')))->assertJsonPath('meta.total', 2);
    $this->actingAs($this->manager)->getJson($this->tenantUrl('api/v1/resource/lead?filters[source]=whatsapp'))->assertJsonPath('meta.total', 2);
    $this->actingAs($this->manager)->getJson($this->tenantUrl('api/v1/resource/lead?sort=full_name'))->assertJsonPath('data.0.title', 'كريم');
});

it('logs changes and raises StatusChanged', function () {
    Event::fake([StatusChanged::class]);

    $id = $this->actingAs($this->salesUser)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload())
        ->json('data.id');

    $this->actingAs($this->salesUser)
        ->putJson($this->tenantUrl("api/v1/resource/lead/{$id}"), ['status' => 'qualified'])
        ->assertOk()
        ->assertJsonPath('data.values.status', 'qualified');

    Event::assertDispatched(StatusChanged::class, fn (StatusChanged $e) => $e->is('Lead') && $e->from === 'new' && $e->to === 'qualified');

    $update = Activity::query()->where('log_name', 'Lead')->where('event', 'updated')->sole();

    expect($update->properties->get('old'))->toBe(['status' => 'new'])
        ->and($update->properties->get('attributes'))->toBe(['status' => 'qualified'])
        ->and($update->causer_id)->toBe($this->salesUser->id);
});

it('stores tenant custom fields in the custom column', function () {
    DB::table('custom_fields')->insert([
        'doctype' => 'Lead',
        'name' => 'budget',
        'type' => 'Currency',
        'label' => json_encode(['ar' => 'الميزانية']),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    app(DocTypeRegistry::class)->flushTenantLayer();

    $response = $this->actingAs($this->manager)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload(['budget' => 150000]))
        ->assertCreated();

    expect((float) $response->json('data.values.budget'))->toBe(150000.0)
        ->and(DB::table('crm_leads')->value('custom'))->toContain('budget');
});

it('applies tenant customizations on top of the shipped definition', function () {
    DB::table('doctype_customizations')->insert([
        'doctype' => 'Lead',
        'field' => 'email',
        'property' => 'required',
        'value' => json_encode(true),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    app(DocTypeRegistry::class)->flushTenantLayer();

    $this->actingAs($this->manager)
        ->postJson($this->tenantUrl('api/v1/resource/lead'), leadPayload(['email' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

it('requires authentication', function () {
    $this->getJson($this->tenantUrl('api/v1/resource/lead'))->assertUnauthorized();
});

it('returns 404 for unknown doctypes', function () {
    $this->actingAs($this->manager)->getJson($this->tenantUrl('api/v1/resource/spaceship'))->assertNotFound();
});
