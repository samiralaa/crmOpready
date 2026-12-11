<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\AI\Models\ConversationInsight;
use Modules\Automation\Models\Rule;
use Modules\Core\Support\Roles;
use Modules\Messaging\Models\Channel;
use Modules\Messaging\Models\Conversation;
use Modules\Messaging\Services\InboundProcessor;

beforeEach(function () {
    config(['services.ai.driver' => 'demo', 'services.ai.daily_limit' => 300]);

    $this->admin = $this->userWithRole(Roles::SYSTEM_MANAGER);
    $this->manager = $this->userWithRole(Roles::SALES_MANAGER);
    $this->sales = $this->userWithRole(Roles::SALES_USER);

    $this->channel = Channel::query()->create(['name' => 'تجريبي', 'default_owner_id' => $this->sales->id]);
});

function customerSays(string $text, string $from = '966501112222', string $name = 'فهد العتيبي'): Conversation
{
    app(InboundProcessor::class)->receive(test()->channel, [
        'id' => 'wamid.'.Str::uuid(),
        'from' => $from,
        'timestamp' => (string) now()->timestamp,
        'type' => 'text',
        'text' => ['body' => $text],
    ], $name);

    return Conversation::query()->where('wa_id', $from)->sole();
}

it('rates a chat, suggests replies in the customer\'s dialect and saves the rating on the lead', function () {
    customerSays('السلام عليكم، عندنا 12 مندوب ونبي نظام يربط الواتساب');
    $conversation = customerSays('كم السعر؟ ونبي نبدأ الشهر الجاي');

    $this->actingAs($this->sales)->post($this->tenantUrl("app/inbox/{$conversation->id}/insight"))->assertSessionHasNoErrors();

    $insight = ConversationInsight::query()->sole();
    $lead = DB::table('crm_leads')->where('id', $conversation->lead_id)->first();

    expect($insight->temperature)->toBe('hot')
        ->and($insight->score)->toBeGreaterThanOrEqual(70)
        ->and($insight->language)->toBe('سعودي')
        ->and($insight->replies)->toHaveCount(3)
        ->and($insight->replies[0])->toContain('فهد')
        ->and($insight->key_points)->toContain('مندوب: 12')
        ->and($lead->ai_temperature)->toBe('hot')
        ->and($lead->ai_score)->toBe($insight->score)
        ->and($lead->ai_summary)->toBe($insight->summary);

    // Same messages: no second (paid) analysis.
    $this->actingAs($this->sales)->post($this->tenantUrl("app/inbox/{$conversation->id}/insight"));
    expect(ConversationInsight::query()->count())->toBe(1);

    $this->actingAs($this->sales)->get($this->tenantUrl("app/inbox?view=all&c={$conversation->id}"))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.ai', true)
            ->where('active.insight.temperature', 'hot')
            ->where('active.insight.last_message_id', fn ($id) => $id === $page->toArray()['props']['active']['last_message_id']));

    // Starter rule: a hot lead alerts the sales manager.
    expect($this->manager->notifications()->sole()->data['title'])->toContain('عميل ساخن: فهد العتيبي');
});

it('rates a cold, unhappy customer as cold and answers in Egyptian Arabic', function () {
    $conversation = customerSays('الخدمة غالي جداً ومش مهتم دلوقتي', '201001234567', 'منى');

    $this->actingAs($this->admin)->post($this->tenantUrl("app/inbox/{$conversation->id}/insight"));

    $insight = ConversationInsight::query()->sole();
    expect($insight->temperature)->toBe('cold')
        ->and($insight->sentiment)->toBe('negative')
        ->and($insight->language)->toBe('مصري');
});

it('calls Claude with a forced tool and keeps only well-formed results', function () {
    config(['services.ai.driver' => 'anthropic', 'services.ai.anthropic_key' => 'sk-test', 'services.ai.model' => 'claude-haiku-5-5']);

    Http::fake(['api.anthropic.com/*' => Http::response([
        'id' => 'msg_1',
        'type' => 'message',
        'model' => 'claude-haiku-5-5',
        'stop_reason' => 'tool_use',
        'content' => [[
            'type' => 'tool_use',
            'id' => 'toolu_1',
            'name' => 'conversation_insight',
            'input' => [
                'summary' => 'العميل يريد نظام CRM لفريق من 12 مندوباً ويسأل عن السعر.',
                'key_points' => ['12 مندوب', 'يريد البدء الشهر القادم'],
                'intent' => 'pricing',
                'sentiment' => 'positive',
                'score' => 140,
                'temperature' => 'boiling',
                'reasons' => ['سأل عن السعر'],
                'next_step' => 'أرسل عرض سعر.',
                'replies' => ['هلا فهد، كم عدد المستخدمين؟', 'يناسبك اتصال بكرة؟', 'أرسل لك العرض اليوم.', 'رد رابع زائد'],
                'language' => 'سعودي',
            ],
        ]],
        'usage' => ['input_tokens' => 820, 'output_tokens' => 210],
    ])]);

    $conversation = customerSays('كم السعر لـ 12 مندوب؟');

    $this->actingAs($this->sales)->post($this->tenantUrl("app/inbox/{$conversation->id}/insight"))->assertSessionMissing('error');

    Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://api.anthropic.com/v1/messages'
        && $request->hasHeader('x-api-key', 'sk-test')
        && $request->hasHeader('anthropic-version')
        && $request['model'] === 'claude-haiku-5-5'
        && $request['tool_choice'] === ['type' => 'tool', 'name' => 'conversation_insight', 'disable_parallel_tool_use' => true]
        && str_contains($request['messages'][0]['content'], 'كم السعر لـ 12 مندوب؟')
        && ! isset($request['temperature']));

    $insight = ConversationInsight::query()->sole();
    expect($insight->score)->toBe(100)
        ->and($insight->temperature)->toBe('hot') // invalid value replaced from the score
        ->and($insight->replies)->toHaveCount(3)
        ->and($insight->input_tokens)->toBe(820)
        ->and($insight->model)->toBe('claude-haiku-5-5');
});

it('shows provider errors without breaking the inbox', function () {
    config(['services.ai.driver' => 'anthropic', 'services.ai.anthropic_key' => 'sk-test']);
    Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], 401)]);

    $conversation = customerSays('مرحبا');

    $this->actingAs($this->sales)->post($this->tenantUrl("app/inbox/{$conversation->id}/insight"))
        ->assertSessionHas('error', fn (string $error) => str_contains($error, 'invalid x-api-key'));

    expect(ConversationInsight::query()->count())->toBe(0);
});

it('respects the daily limit and the off switch', function () {
    config(['services.ai.daily_limit' => 1]);

    $first = customerSays('مرحبا', '966500000001');
    $second = customerSays('مرحبا', '966500000002');

    $this->actingAs($this->sales)->post($this->tenantUrl("app/inbox/{$first->id}/insight"))->assertSessionMissing('error');
    $this->actingAs($this->sales)->post($this->tenantUrl("app/inbox/{$second->id}/insight"))->assertSessionHas('error');

    config(['services.ai.driver' => 'off']);
    $this->actingAs($this->sales)->get($this->tenantUrl("app/inbox?view=all&c={$first->id}"))
        ->assertInertia(fn (Assert $page) => $page->where('can.ai', false)->where('active.insight', null));
});

it('analyses new chats from an automation rule and uses the result in the next action', function () {
    Rule::query()->update(['is_active' => false]);
    Rule::query()->create([
        'name' => 'تحليل أول رسالة',
        'is_active' => true,
        'trigger' => Rule::WHATSAPP_RECEIVED,
        'trigger_value' => 'new',
        'conditions' => [],
        'actions' => [
            ['type' => 'analyze_conversation'],
            ['type' => 'notify', 'to' => 'owner', 'title' => '{{contact_name}}: {{ai_temperature}} {{ai_score}}%', 'body' => '{{ai_next_step}}'],
        ],
        'created_by' => $this->admin->id,
    ]);

    customerSays('عايز أعرف السعر بكام ونبدأ امتى', '201112223333', 'كريم');

    $notification = $this->sales->notifications()->sole();
    $insight = ConversationInsight::query()->sole();

    expect($notification->data['title'])->toBe("كريم: {$insight->temperature} {$insight->score}%")
        ->and($notification->data['body'])->toBe($insight->next_step);
});
