<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;

beforeEach(function () {
    $this->manager = $this->userWithRole(Roles::SALES_MANAGER);
    $this->sales = $this->userWithRole(Roles::SALES_USER);
});

function api(string $doctype, string $suffix = ''): string
{
    return test()->tenantUrl("api/v1/resource/{$doctype}{$suffix}");
}

it('seeds default lost reasons for every new company', function () {
    expect(DB::table('crm_lost_reasons')->count())->toBe(5)
        ->and(DB::table('crm_lost_reasons')->value('number'))->toBe('LR-001');
});

it('creates organizations, contacts and products and offers them as link choices', function () {
    $org = $this->actingAs($this->sales)->postJson(api('organization'), ['name' => 'شركة الأفق', 'industry' => 'contracting'])
        ->assertCreated()->json('data');

    expect($org['number'])->toBe('ORG-00001');

    $this->actingAs($this->sales)->postJson(api('contact'), ['full_name' => 'هالة', 'organization_id' => $org['id']])
        ->assertCreated()
        ->assertJsonPath('data.values.organization_id', $org['id']);

    // Sales users may read products but not create them.
    $this->actingAs($this->sales)->postJson(api('product'), ['name' => 'خدمة'])->assertForbidden();
    $this->actingAs($this->manager)->postJson(api('product'), ['name' => 'خدمة', 'price' => 100])
        ->assertCreated()
        ->assertJsonPath('data.values.is_active', true)
        ->assertJsonPath('data.values.tax_rate', 15);

    $this->actingAs($this->sales)
        ->get($this->tenantUrl('app/contact/new'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('schema.fields.2.name', 'organization_id')
            ->where('schema.fields.2.target_slug', 'organization')
            ->where('schema.fields.2.options.0.label', 'شركة الأفق'));
});

it('needs a lost reason to lose a deal and sets probability from the stage', function () {
    $deal = $this->actingAs($this->sales)->postJson(api('deal'), ['title' => 'صفقة تجربة', 'amount' => 1000])
        ->assertCreated()->json('data');

    expect($deal['number'])->toStartWith('DEAL-')
        ->and($deal['values']['stage'])->toBe('new')
        ->and((float) $deal['values']['probability'])->toBe(10.0);

    $this->actingAs($this->sales)->putJson(api('deal', "/{$deal['id']}"), ['stage' => 'negotiation'])
        ->assertOk()
        ->assertJsonPath('data.values.probability', 75);

    $this->actingAs($this->sales)->putJson(api('deal', "/{$deal['id']}"), ['stage' => 'lost'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lost_reason_id']);

    $reason = DB::table('crm_lost_reasons')->value('id');

    $this->actingAs($this->sales)->putJson(api('deal', "/{$deal['id']}"), ['stage' => 'lost', 'lost_reason_id' => $reason])
        ->assertOk()
        ->assertJsonPath('data.values.probability', 0);
});

it('saves quote items and computes the totals on the server', function () {
    $org = $this->actingAs($this->manager)->postJson(api('organization'), ['name' => 'عميل العرض'])->json('data.id');

    $quote = $this->actingAs($this->manager)->postJson(api('quote'), [
        'organization_id' => $org,
        'discount_percent' => 10,
        'items' => [
            ['description' => 'تهيئة', 'qty' => 1, 'rate' => 1000],
            ['description' => 'اشتراك', 'qty' => 12, 'rate' => 50, 'amount' => 999999],
        ],
    ])->assertCreated()->json('data');

    // subtotal 1600, discount 160, tax 15% of 1440 = 216, total 1656
    expect($quote['number'])->toStartWith('QT-')
        ->and((float) $quote['values']['subtotal'])->toBe(1600.0)
        ->and((float) $quote['values']['tax_amount'])->toBe(216.0)
        ->and((float) $quote['values']['total'])->toBe(1656.0)
        ->and($quote['values']['items'])->toHaveCount(2)
        ->and((float) $quote['values']['items'][1]['amount'])->toBe(600.0);

    // Replace the items: totals follow.
    $this->actingAs($this->manager)->putJson(api('quote', "/{$quote['id']}"), [
        'items' => [['description' => 'تهيئة', 'qty' => 2, 'rate' => 1000]],
    ])->assertOk()
        ->assertJsonPath('data.values.subtotal', '2000.0000')
        ->assertJsonCount(1, 'data.values.items');

    // Changing only the discount recomputes from the saved rows.
    $this->actingAs($this->manager)->putJson(api('quote', "/{$quote['id']}"), ['discount_percent' => 0])
        ->assertOk()
        ->assertJsonPath('data.values.total', '2300.0000');

    $this->actingAs($this->manager)->postJson(api('quote'), ['organization_id' => $org, 'items' => [['qty' => 1]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.description', 'items.0.rate']);

    $this->actingAs($this->manager)->get($this->tenantUrl("app/quote/{$quote['id']}/print"))
        ->assertOk()
        ->assertSee('عرض سعر')
        ->assertSee('عميل العرض')
        ->assertSee('2,300.00');
});

it('keeps child doctypes out of the screens and API', function () {
    $this->actingAs($this->manager)->get($this->tenantUrl('app/quote-item'))->assertNotFound();
    $this->actingAs($this->manager)->getJson(api('quote-item'))->assertNotFound();
});

it('converts a qualified lead into an organization, a contact and a deal', function () {
    $lead = $this->actingAs($this->sales)->postJson(api('lead'), [
        'full_name' => 'سامي', 'company_name' => 'شركة سامي', 'mobile' => '+201000000777', 'status' => 'contacted',
    ])->json('data');

    $this->actingAs($this->sales)->putJson(api('lead', "/{$lead['id']}"), ['status' => 'qualified'])->assertOk();

    $lead = DB::table('crm_leads')->find($lead['id']);
    $deal = DB::table('crm_deals')->find($lead->deal_id);

    expect($lead->organization_id)->not->toBeNull()
        ->and($lead->contact_id)->not->toBeNull()
        ->and($deal->title)->toBe('شركة سامي')
        ->and($deal->stage)->toBe('qualification')
        ->and($deal->lead_id)->toBe($lead->id)
        ->and($deal->owner_id)->toBe($this->sales->id)
        ->and(DB::table('contacts')->where('id', $lead->contact_id)->value('mobile'))->toBe('+201000000777');

    // Qualifying again does not create a second deal.
    $this->actingAs($this->sales)->putJson(api('lead', "/{$lead->id}"), ['status' => 'contacted'])->assertOk();
    $this->actingAs($this->sales)->putJson(api('lead', "/{$lead->id}"), ['status' => 'qualified'])->assertOk();

    expect(DB::table('crm_deals')->count())->toBe(1);
});

it('shows deals on a kanban board with totals per stage', function () {
    $this->actingAs($this->manager)->postJson(api('deal'), ['title' => 'أ', 'amount' => 100, 'stage' => 'proposal']);
    $this->actingAs($this->manager)->postJson(api('deal'), ['title' => 'ب', 'amount' => 250, 'stage' => 'proposal']);

    $this->actingAs($this->manager)
        ->get($this->tenantUrl('app/deal/kanban'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('DocType/Kanban')
            ->where('sum_field', 'amount')
            ->where('columns.2.value', 'proposal')
            ->where('columns.2.count', 2)
            ->where('columns.2.sum', 350)
            ->has('columns.2.records', 2));
});

it('builds the sales report from what the user may see', function () {
    $this->actingAs($this->sales)->postJson(api('deal'), ['title' => 'خاصة بالمندوب', 'amount' => 500, 'stage' => 'won']);
    $this->actingAs($this->manager)->postJson(api('deal'), ['title' => 'خاصة بالمدير', 'amount' => 900, 'stage' => 'won']);
    $this->actingAs($this->sales)->postJson(api('lead'), ['full_name' => 'ع', 'source' => 'website']);

    $this->actingAs($this->sales)
        ->get($this->tenantUrl('app/reports/sales'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Sales')
            ->where('pipeline.4.value', 'won')
            ->where('pipeline.4.count', 1)
            ->where('pipeline.4.amount', 500)
            ->where('sources.0.total', 1));

    $this->actingAs($this->manager)
        ->get($this->tenantUrl('app/reports/sales'))
        ->assertInertia(fn (Assert $page) => $page->where('pipeline.4.amount', 1400));
});

it('lets only system managers manage users and roles', function () {
    $admin = $this->userWithRole(Roles::SYSTEM_MANAGER);

    $this->actingAs($this->sales)->get($this->tenantUrl('app/settings/users'))->assertForbidden();

    $this->actingAs($admin)->get($this->tenantUrl('app/settings/users'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Settings/Users')->has('users', 3));

    $this->actingAs($admin)->post($this->tenantUrl('app/settings/users'), [
        'name' => 'موظف جديد', 'email' => 'new@company.test', 'password' => 'secret-123', 'roles' => [Roles::SALES_USER],
    ])->assertRedirect('/app/settings/users');

    $user = User::query()->where('email', 'new@company.test')->sole();
    expect($user->hasRole(Roles::SALES_USER))->toBeTrue();

    $this->actingAs($admin)->put($this->tenantUrl("app/settings/users/{$admin->id}"), [
        'name' => $admin->name, 'email' => $admin->email, 'roles' => [Roles::SALES_USER],
    ])->assertSessionHasErrors('roles');
});

it('shows every workspace with its links', function () {
    $admin = $this->userWithRole(Roles::SYSTEM_MANAGER);

    $this->actingAs($admin)
        ->get($this->tenantUrl('app/settings'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('workspace.key', 'settings')
            ->where('menu.0.key', 'sales')
            ->where('menu.3.key', 'settings')
            ->where('link_cards.0.links.0.href', '/app/lost-reason'));
});
