<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Automation\Models\Run;
use Modules\Core\Support\Roles;

beforeEach(function () {
    $this->userWithRole(Roles::SYSTEM_MANAGER); // automation rules run as a system manager
    $this->manager = $this->userWithRole(Roles::SALES_MANAGER, ['name' => 'مدير المبيعات', 'email' => 'boss@example.com']);
    $this->sales = $this->userWithRole(Roles::SALES_USER, ['name' => 'ريم', 'email' => 'reem@example.com']);
});

it('offers the importable fields of a document type', function () {
    $this->actingAs($this->manager)->get($this->tenantUrl('app/lead/import'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('DocType/Import')
            ->where('fields.0.name', 'full_name')
            ->where('fields.0.required', true)
            ->where('fields', fn ($fields) => ! collect($fields)->contains('name', 'ai_score') && ! collect($fields)->contains('name', 'deal_id')));

    // Products are read-only for sales users.
    $this->actingAs($this->sales)->get($this->tenantUrl('app/product/import'))->assertForbidden();
});

it('imports rows like the form would, translating labels, links, dates and Arabic digits', function () {
    $org = $this->actingAs($this->manager)->postJson($this->tenantUrl('api/v1/resource/organization'), ['name' => 'شركة الأفق'])->json('data');

    $response = $this->actingAs($this->manager)->postJson($this->tenantUrl('app/contact/import'), [
        'first_row' => 2,
        'rows' => [
            ['full_name' => 'هالة', 'organization_id' => 'شركة الأفق', 'mobile' => '٠٥٠١٢٣٤٥٦٧', 'owner_id' => 'reem@example.com'],
            ['full_name' => 'سامي', 'organization_id' => $org['number'], 'owner_id' => 'ريم'],
            ['full_name' => '', 'mobile' => '0500000000'],
            ['full_name' => 'خالد', 'email' => 'not-an-email'],
        ],
    ])->assertOk();

    $response->assertJsonPath('created', 2)
        ->assertJsonPath('errors.0.row', 4)
        ->assertJsonPath('errors.1.row', 5);

    $contacts = DB::table('contacts')->orderBy('id')->get();

    expect($contacts)->toHaveCount(2)
        ->and($contacts[0]->organization_id)->toBe($org['id'])
        ->and($contacts[0]->mobile)->toBe('0501234567')
        ->and($contacts[0]->owner_id)->toBe($this->sales->id)
        ->and($contacts[1]->organization_id)->toBe($org['id'])
        ->and($contacts[0]->number)->toBe('CON-00001');
});

it('accepts choice labels, Excel dates and yes/no words', function () {
    $this->actingAs($this->manager)->postJson($this->tenantUrl('app/lead/import'), [
        'rows' => [['full_name' => 'نورة', 'source' => 'واتساب', 'status' => 'Contacted']],
    ])->assertJsonPath('created', 1);

    $lead = DB::table('crm_leads')->sole();
    expect($lead->source)->toBe('whatsapp')->and($lead->status)->toBe('contacted');

    $this->actingAs($this->manager)->postJson($this->tenantUrl('app/deal/import'), [
        'rows' => [['title' => 'توريد', 'amount' => '١٢,٥٠٠', 'expected_close' => '46022', 'stage' => 'عرض سعر']],
    ])->assertJsonPath('created', 1);

    $deal = DB::table('crm_deals')->sole();
    expect((float) $deal->amount)->toBe(12500.0)
        ->and(substr((string) $deal->expected_close, 0, 10))->toBe('2025-12-31')
        ->and($deal->stage)->toBe('proposal');

    $this->actingAs($this->manager)->postJson($this->tenantUrl('app/product/import'), [
        'rows' => [['name' => 'خدمة', 'code' => 'S-1', 'is_active' => 'لا', 'price' => '100']],
    ])->assertJsonPath('created', 1);

    expect((bool) DB::table('products')->value('is_active'))->toBeFalse();
});

it('reports duplicates and skips automation unless asked', function () {
    $rows = [['full_name' => 'أحمد', 'mobile' => '0501111111'], ['full_name' => 'أحمد ٢', 'mobile' => '0501111111']];

    $this->actingAs($this->manager)->postJson($this->tenantUrl('app/lead/import'), ['rows' => $rows])
        ->assertJsonPath('created', 1)
        ->assertJsonPath('errors.0.row', 3);

    // The starter "call every new lead" rule did not run for the import...
    expect(DB::table('crm_activities')->count())->toBe(0)->and(Run::query()->count())->toBe(0);

    // ...but does when the person ticks the box.
    $this->actingAs($this->manager)->postJson($this->tenantUrl('app/lead/import'), [
        'rows' => [['full_name' => 'منى', 'mobile' => '0502222222']],
        'run_automation' => true,
    ])->assertJsonPath('created', 1);

    expect(DB::table('crm_activities')->count())->toBe(1);
});

it('keeps sales users within their permissions', function () {
    // Sales users cannot choose the owner: the column is ignored and they own the lead.
    $this->actingAs($this->sales)->postJson($this->tenantUrl('app/lead/import'), [
        'rows' => [['full_name' => 'عميل', 'owner_id' => 'boss@example.com']],
    ])->assertJsonPath('created', 1);

    expect(DB::table('crm_leads')->value('owner_id'))->toBe($this->sales->id);

    $this->actingAs($this->sales)->postJson($this->tenantUrl('app/product/import'), ['rows' => [['name' => 'x']]])->assertForbidden();
});
