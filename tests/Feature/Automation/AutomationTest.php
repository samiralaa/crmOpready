<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Automation\Models\Rule;
use Modules\Automation\Models\Run;
use Modules\Core\Support\Roles;
use Modules\Messaging\Models\Channel;
use Modules\Messaging\Models\Conversation;
use Modules\Messaging\Models\Message;
use Modules\Messaging\Services\InboundProcessor;

beforeEach(function () {
    $this->admin = $this->userWithRole(Roles::SYSTEM_MANAGER);
    $this->manager = $this->userWithRole(Roles::SALES_MANAGER);
    $this->sales = $this->userWithRole(Roles::SALES_USER);
    $this->sales2 = $this->userWithRole(Roles::SALES_USER);
});

function rule(array $attributes): Rule
{
    return Rule::query()->create([
        'name' => 'قاعدة',
        'is_active' => true,
        'conditions' => [],
        'created_by' => test()->admin->id,
        ...$attributes,
    ]);
}

function lead(array $values, $as = null): array
{
    return test()->actingAs($as ?? test()->manager)
        ->postJson(test()->tenantUrl('api/v1/resource/lead'), $values)
        ->assertCreated()
        ->json('data');
}

it('ships starter rules for every new company', function () {
    expect(Rule::query()->count())->toBe(6)
        ->and(Rule::query()->where('is_active', true)->count())->toBe(4);
});

it('creates a follow-up call for every new lead (starter rule)', function () {
    $lead = lead(['full_name' => 'سامي', 'owner_id' => $this->sales->id]);

    $activity = DB::table('crm_activities')->sole();

    expect($activity->subject)->toBe('اتصال بـ سامي')
        ->and($activity->type)->toBe('call')
        ->and($activity->lead_id)->toBe($lead['id'])
        ->and($activity->owner_id)->toBe($this->sales->id)
        ->and(Run::query()->sole()->status)->toBe('done');
});

it('assigns new leads in rotation, only when conditions match', function () {
    Rule::query()->update(['is_active' => false]);
    rule([
        'doctype' => 'Lead',
        'trigger' => Rule::CREATED,
        'conditions' => [['field' => 'source', 'operator' => 'equals', 'value' => 'whatsapp']],
        'actions' => [['type' => 'assign_owner', 'mode' => 'round_robin', 'role' => Roles::SALES_USER]],
    ]);

    $owners = collect(range(1, 3))->map(fn (int $i) => lead(['full_name' => "عميل $i", 'source' => 'whatsapp'])['id'])
        ->map(fn (int $id) => DB::table('crm_leads')->where('id', $id)->value('owner_id'))
        ->all();

    $other = lead(['full_name' => 'من الموقع', 'source' => 'website']);

    expect($owners)->toBe([$this->sales->id, $this->sales2->id, $this->sales->id])
        ->and(DB::table('crm_leads')->where('id', $other['id'])->value('owner_id'))->toBe($this->manager->id);
});

it('notifies a role when a deal is lost (starter rule) and shows it in the bell', function () {
    $deal = $this->actingAs($this->sales)->postJson($this->tenantUrl('api/v1/resource/deal'), ['title' => 'توريد أجهزة', 'amount' => 5000])->json('data');
    $reason = DB::table('crm_lost_reasons')->value('id');

    $this->actingAs($this->sales)->putJson($this->tenantUrl("api/v1/resource/deal/{$deal['id']}"), ['stage' => 'lost', 'lost_reason_id' => $reason])->assertOk();

    $notification = $this->manager->notifications()->sole();
    expect($notification->data['title'])->toBe('خسارة صفقة توريد أجهزة')
        ->and($notification->data['url'])->toBe("/app/deal/{$deal['id']}")
        ->and($this->sales->notifications()->count())->toBe(0);

    $this->actingAs($this->manager)->getJson($this->tenantUrl('app/notifications'))
        ->assertJsonPath('unread', 1)
        ->assertJsonPath('items.0.title', 'خسارة صفقة توريد أجهزة');

    $this->actingAs($this->manager)->get($this->tenantUrl("app/notifications/{$notification->id}"))->assertRedirect("/app/deal/{$deal['id']}");
    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('sets fields when a status changes without triggering itself again', function () {
    Rule::query()->update(['is_active' => false]);
    rule([
        'doctype' => 'Lead',
        'trigger' => Rule::UPDATED,
        'trigger_value' => 'status',
        'conditions' => [['field' => 'status', 'operator' => 'equals', 'value' => 'contacted']],
        'actions' => [
            ['type' => 'set_field', 'field' => 'notes', 'value' => 'تم التواصل بواسطة {{owner_name}}'],
            ['type' => 'notify', 'to' => 'owner', 'title' => 'تم تحديث {{full_name}}'],
        ],
    ]);

    $lead = lead(['full_name' => 'نورة'], $this->sales);
    $this->actingAs($this->sales)->putJson($this->tenantUrl("api/v1/resource/lead/{$lead['id']}"), ['email' => 'n@example.com'])->assertOk();
    expect(Run::query()->count())->toBe(0); // status did not change

    $this->actingAs($this->sales)->putJson($this->tenantUrl("api/v1/resource/lead/{$lead['id']}"), ['status' => 'contacted'])->assertOk();

    expect(DB::table('crm_leads')->where('id', $lead['id'])->value('notes'))->toBe('تم التواصل بواسطة '.$this->sales->name)
        ->and(Run::query()->count())->toBe(1)
        ->and($this->sales->notifications()->count())->toBe(1);
});

it('auto-replies to the first WhatsApp message with a template and notifies the owner', function () {
    $channel = Channel::query()->create(['name' => 'تجريبي', 'driver' => 'fake', 'default_country_code' => '966', 'default_owner_id' => $this->sales->id]);
    $template = $channel->templates()->create(['name' => 'welcome', 'language' => 'ar', 'body' => 'أهلاً {{1}}، شكراً لتواصلك مع {{2}}.', 'variables' => 2]);

    rule([
        'trigger' => Rule::WHATSAPP_RECEIVED,
        'trigger_value' => 'new',
        'actions' => [['type' => 'send_whatsapp_template', 'template_id' => $template->id, 'params' => ['{{contact_name}}', '{{company}}']]],
    ]);

    $receive = fn (string $id, string $text) => app(InboundProcessor::class)->receive($channel, [
        'id' => $id, 'from' => '966501230000', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => $text],
    ], 'ريم');

    $receive('wamid.1', 'مرحبا');
    $receive('wamid.2', 'عندي سؤال');

    $out = Message::query()->where('direction', 'out')->get();

    expect($out)->toHaveCount(1) // only for the new conversation
        ->and($out[0]->body)->toBe('أهلاً ريم، شكراً لتواصلك مع '.$this->tenant->name.'.')
        ->and($this->sales->notifications()->count())->toBe(2) // starter rule: every message
        ->and($this->sales->notifications()->get()->pluck('data.body')->sort()->values()->all())->toBe(['عندي سؤال', 'مرحبا'])
        ->and($this->sales->notifications()->first()->data['url'])->toBe('/app/inbox?view=all&c='.Conversation::query()->sole()->id)
        ->and(Conversation::query()->sole()->lead_id)->not->toBeNull();
});

it('logs failures instead of breaking the save', function () {
    Rule::query()->update(['is_active' => false]);
    rule([
        'doctype' => 'Lead',
        'trigger' => Rule::CREATED,
        'actions' => [['type' => 'send_whatsapp_text', 'text' => 'hi']],
    ]);

    lead(['full_name' => 'بدون واتساب', 'mobile' => '0501111111']);

    expect(Run::query()->sole())->status->toBe('failed')
        ->message->toContain('واتساب');
});

it('lets only system managers manage rules, with validation', function () {
    $this->actingAs($this->manager)->get($this->tenantUrl('app/settings/automation'))->assertForbidden();

    $this->actingAs($this->admin)->post($this->tenantUrl('app/settings/automation'), [
        'name' => 'خاطئة',
        'trigger' => 'status_changed',
        'doctype' => 'Lead',
        'conditions' => [['field' => 'nope', 'operator' => 'equals', 'value' => 'x']],
        'actions' => [['type' => 'set_field', 'field' => 'unknown']],
    ])->assertSessionHasErrors(['conditions.0', 'actions.0']);

    $this->actingAs($this->admin)->post($this->tenantUrl('app/settings/automation'), [
        'name' => 'صفقة كبيرة',
        'trigger' => 'created',
        'doctype' => 'Deal',
        'is_active' => true,
        'conditions' => [['field' => 'amount', 'operator' => 'greater_than', 'value' => '100000']],
        'actions' => [['type' => 'notify', 'to' => 'role', 'role' => Roles::SALES_MANAGER, 'title' => 'صفقة كبيرة: {{title}}', 'junk' => 'dropped']],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $rule = Rule::query()->where('name', 'صفقة كبيرة')->sole();
    expect($rule->actions[0])->not->toHaveKey('junk')->and($rule->created_by)->toBe($this->admin->id);

    $this->actingAs($this->sales)->postJson($this->tenantUrl('api/v1/resource/deal'), ['title' => 'صغيرة', 'amount' => 500]);
    $this->actingAs($this->sales)->postJson($this->tenantUrl('api/v1/resource/deal'), ['title' => 'كبيرة', 'amount' => 250000]);

    expect($this->manager->notifications()->sole()->data['title'])->toBe('صفقة كبيرة: كبيرة');

    $this->actingAs($this->admin)->post($this->tenantUrl("app/settings/automation/{$rule->id}/toggle"))->assertRedirect();
    expect($rule->fresh()->is_active)->toBeFalse();
});
