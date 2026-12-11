<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Support\Roles;
use Modules\DocType\Registry\DocTypeRegistry;

beforeEach(function () {
    $this->admin = $this->userWithRole(Roles::SYSTEM_MANAGER);
    $this->manager = $this->userWithRole(Roles::SALES_MANAGER);
});

it('lets only system managers customize fields', function () {
    $this->actingAs($this->manager)->get($this->tenantUrl('app/settings/customize'))->assertForbidden();

    $this->actingAs($this->admin)->get($this->tenantUrl('app/settings/customize'))
        ->assertInertia(fn (Assert $page) => $page->component('Settings/Customize')->where('doctypes', fn ($list) => collect($list)->contains('name', 'Lead') && ! collect($list)->contains('name', 'QuoteItem')));
});

it('adds custom fields that work in forms, the API, imports and lists', function () {
    $this->actingAs($this->admin)->post($this->tenantUrl('app/settings/customize/lead/fields'), [
        'label_ar' => 'الفرع', 'label_en' => 'Branch', 'type' => 'Select', 'options' => ['الرياض', 'جدة', ' ', 'الرياض'], 'in_list' => true,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->post($this->tenantUrl('app/settings/customize/lead/fields'), [
        'label_ar' => 'عدد الموظفين', 'type' => 'Int', 'required' => true,
    ])->assertSessionHasNoErrors();

    $fields = DB::table('custom_fields')->orderBy('position')->get();
    expect($fields->pluck('name')->all())->toBe(['cf_branch', 'cf_field'])
        ->and(json_decode($fields[0]->options, true))->toBe(['الرياض', 'جدة']);

    app(DocTypeRegistry::class)->flushTenantLayer();

    $this->actingAs($this->admin)->postJson($this->tenantUrl('api/v1/resource/lead'), ['full_name' => 'عميل'])
        ->assertUnprocessable()->assertJsonValidationErrors('custom.cf_field');

    $lead = $this->actingAs($this->admin)->postJson($this->tenantUrl('api/v1/resource/lead'), ['full_name' => 'عميل', 'cf_branch' => 'جدة', 'cf_field' => 25])
        ->assertCreated()->json('data');

    expect($lead['values']['cf_branch'])->toBe('جدة');

    $this->actingAs($this->admin)->postJson($this->tenantUrl('app/lead/import'), [
        'rows' => [['full_name' => 'من الملف', 'cf_branch' => 'الرياض', 'cf_field' => '١٢']],
    ])->assertJsonPath('created', 1);

    $this->actingAs($this->admin)->get($this->tenantUrl('app/lead'))
        ->assertInertia(fn (Assert $page) => $page->where('schema.list_fields', fn ($list) => collect($list)->contains('cf_branch')));
});

it('renames, hides and resets standard fields, but never hides required ones', function () {
    $this->actingAs($this->admin)->put($this->tenantUrl('app/settings/customize/lead/standard/company_name'), [
        'label_ar' => 'المنشأة', 'label_en' => 'Business', 'hidden' => false, 'in_list' => true,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->put($this->tenantUrl('app/settings/customize/lead/standard/email'), [
        'label_ar' => 'الإيميل', 'hidden' => true,
    ]);

    app(DocTypeRegistry::class)->flushTenantLayer();
    $lead = app(DocTypeRegistry::class)->get('Lead');

    expect($lead->field('company_name')?->label('ar'))->toBe('المنشأة')
        ->and($lead->field('company_name')?->inList)->toBeTrue()
        ->and($lead->field('email')?->hidden)->toBeTrue();

    $this->actingAs($this->admin)->put($this->tenantUrl('app/settings/customize/lead/standard/full_name'), [
        'label_ar' => 'الاسم', 'hidden' => true,
    ])->assertSessionHas('error');

    $this->actingAs($this->admin)->put($this->tenantUrl('app/settings/customize/lead/standard/company_name'), ['label_ar' => 'x', 'reset' => true]);

    app(DocTypeRegistry::class)->flushTenantLayer();
    expect(app(DocTypeRegistry::class)->get('Lead')->field('company_name')?->label('ar'))->toBe('اسم الشركة');
});

it('keeps saved values when a field is removed, and reorders fields', function () {
    foreach (['أ', 'ب'] as $label) {
        $this->actingAs($this->admin)->post($this->tenantUrl('app/settings/customize/contact/fields'), ['label_ar' => $label, 'type' => 'Data']);
    }

    [$first, $second] = DB::table('custom_fields')->orderBy('position')->pluck('id')->all();

    $this->actingAs($this->admin)->post($this->tenantUrl("app/settings/customize/contact/fields/{$second}/move"), ['direction' => 'up']);
    expect(DB::table('custom_fields')->orderBy('position')->pluck('id')->all())->toBe([$second, $first]);

    app(DocTypeRegistry::class)->flushTenantLayer();
    $this->actingAs($this->admin)->postJson($this->tenantUrl('api/v1/resource/contact'), ['full_name' => 'هالة', 'cf_field' => 'قيمة'])->assertCreated();

    $this->actingAs($this->admin)->delete($this->tenantUrl("app/settings/customize/contact/fields/{$first}"));
    expect(DB::table('custom_fields')->count())->toBe(1)
        ->and(json_decode((string) DB::table('contacts')->value('custom'), true))->toBe(['cf_field' => 'قيمة']);
});
