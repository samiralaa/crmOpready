<?php

declare(strict_types=1);

use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\NamingService;
use Modules\DocType\Services\RuleBuilder;
use Modules\DocType\Support\DocTypeDefinition;
use Modules\DocType\Support\FieldType;

it('loads the Lead definition shipped by the CRM module', function () {
    $lead = app(DocTypeRegistry::class)->get('lead');

    expect($lead->name)->toBe('Lead')
        ->and($lead->table)->toBe('crm_leads')
        ->and($lead->slug())->toBe('lead')
        ->and($lead->label('ar'))->toBe('عميل محتمل')
        ->and($lead->titleField)->toBe('full_name')
        ->and($lead->statusField)->toBe('status')
        ->and($lead->field('owner_id')?->type)->toBe(FieldType::Link)
        ->and(array_keys($lead->searchFields()))->toContain('full_name', 'mobile')
        ->and(array_keys($lead->filterFields()))->toBe(['source', 'status', 'owner_id', 'ai_temperature'])
        ->and($lead->casts())->toMatchArray(['custom' => 'array']);
});

it('resolves select options in the requested language', function () {
    $registry = app(DocTypeRegistry::class);
    $status = $registry->get('Lead')->field('status');

    expect($registry->options($status, 'ar')[0])->toBe(['value' => 'new', 'label' => 'جديد', 'color' => 'blue'])
        ->and($registry->options($status, 'en')[2])->toBe(['value' => 'qualified', 'label' => 'Qualified', 'color' => 'green'])
        ->and($registry->optionValues($status))->toBe(['new', 'contacted', 'qualified', 'unqualified']);
});

it('rejects invalid definitions', function (array $data, string $message) {
    expect(fn () => DocTypeDefinition::fromArray($data))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'bad name' => [['name' => 'lead'], 'Invalid DocType name'],
    'unknown field type' => [['name' => 'Thing', 'fields' => [['name' => 'x', 'type' => 'Magic']]], 'unknown type'],
    'link without target' => [['name' => 'Thing', 'fields' => [['name' => 'x', 'type' => 'Link']]], 'needs a target'],
    'reserved field' => [['name' => 'Thing', 'fields' => [['name' => 'number', 'type' => 'Data']]], 'reserved field'],
    'missing title field' => [['name' => 'Thing', 'title_field' => 'nope', 'fields' => [['name' => 'x', 'type' => 'Data']]], 'title field'],
]);

it('parses ERPNext-style naming series', function () {
    $naming = app(NamingService::class);
    $date = now()->setDate(2027, 3, 9);

    expect($naming->parse('LEAD-.YYYY.-.#####', $date))->toBe(['prefix' => 'LEAD-2027-', 'digits' => 5])
        ->and($naming->parse('QT-.YY.MM.-.####', $date))->toBe(['prefix' => 'QT-2703-', 'digits' => 4])
        ->and($naming->parse('INV-', $date))->toBe(['prefix' => 'INV-', 'digits' => 5]);
});

it('builds validation rules from the definition', function () {
    $lead = app(DocTypeRegistry::class)->get('Lead');
    $rules = app(RuleBuilder::class)->rules($lead);

    expect($rules['full_name'])->toContain('required', 'string', 'max:255')
        ->and($rules['email'])->toContain('nullable', 'email')
        ->and($rules['status'][0])->toBe('required')
        ->and($rules)->not->toHaveKey('number');

    $partial = app(RuleBuilder::class)->rules($lead, ignoreId: 5, partial: true, skip: ['owner_id']);

    expect($partial['full_name'][0])->toBe('sometimes')
        ->and($partial)->not->toHaveKey('owner_id');
});
