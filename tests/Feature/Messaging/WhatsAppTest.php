<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Support\Roles;
use Modules\Messaging\Models\Channel;
use Modules\Messaging\Models\Conversation;
use Modules\Messaging\Models\Message;
use Modules\Messaging\Models\MessagingRoute;
use Modules\Messaging\Services\Phone;

beforeEach(function () {
    $this->admin = $this->userWithRole(Roles::SYSTEM_MANAGER);
    $this->manager = $this->userWithRole(Roles::SALES_MANAGER);
    $this->sales = $this->userWithRole(Roles::SALES_USER);

    DB::table('automation_rules')->delete(); // test WhatsApp on its own
    config(['services.whatsapp.app_secret' => 'platform-secret', 'services.whatsapp.verify_token' => 'verify-me']);
});

function metaChannel(array $attributes = []): Channel
{
    return Channel::query()->create([
        'name' => 'المبيعات',
        'driver' => Channel::DRIVER_META,
        'phone_number_id' => '1100220033',
        'waba_id' => '5500660077',
        'access_token' => 'EAAG-test',
        'default_country_code' => '966',
        ...$attributes,
    ]);
}

function webhookPayload(string $phoneNumberId, array $value): array
{
    return [
        'object' => 'whatsapp_business_account',
        'entry' => [[
            'id' => '5500660077',
            'changes' => [[
                'field' => 'messages',
                'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $phoneNumberId], ...$value],
            ]],
        ]],
    ];
}

function postWebhook(array $payload, string $secret = 'platform-secret'): TestResponse
{
    $body = json_encode($payload);

    $response = test()->call('POST', 'http://localhost/webhooks/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret),
    ], $body);

    tenancy()->initialize(test()->tenant); // the webhook ends tenancy when done

    return $response;
}

it('normalizes phone numbers the way WhatsApp writes them', function () {
    expect(Phone::normalize('0501234567', '966'))->toBe('966501234567')
        ->and(Phone::normalize('+966 50 123 4567', '966'))->toBe('966501234567')
        ->and(Phone::normalize('00201001234567', '20'))->toBe('201001234567')
        ->and(Phone::variants('966501234567', '966'))->toContain('0501234567', '+966501234567');
});

it('verifies the webhook with the platform token', function () {
    $this->get('http://localhost/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=verify-me&hub_challenge=42')
        ->assertOk()->assertSee('42');

    $this->get('http://localhost/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=42')
        ->assertForbidden();
});

it('routes incoming messages to the right company and creates a lead for a new number', function () {
    $channel = metaChannel(['default_owner_id' => $this->sales->id]);
    MessagingRoute::query()->create(['tenant_id' => $this->tenant->id, 'external_id' => '1100220033']);

    $payload = webhookPayload('1100220033', [
        'contacts' => [['wa_id' => '966501234567', 'profile' => ['name' => 'سارة']]],
        'messages' => [['from' => '966501234567', 'id' => 'wamid.A1', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'أبغى عرض سعر']]],
    ]);

    postWebhook($payload)->assertOk();
    postWebhook($payload)->assertOk(); // Meta retries: no duplicate

    $conversation = Conversation::query()->sole();
    $lead = DB::table('crm_leads')->sole();

    expect($conversation->wa_id)->toBe('966501234567')
        ->and($conversation->contact_name)->toBe('سارة')
        ->and($conversation->unread_count)->toBe(1)
        ->and($conversation->assigned_to)->toBe($this->sales->id)
        ->and($conversation->lead_id)->toBe($lead->id)
        ->and($lead->full_name)->toBe('سارة')
        ->and($lead->mobile)->toBe('+966501234567')
        ->and($lead->source)->toBe('whatsapp')
        ->and($lead->owner_id)->toBe($this->sales->id)
        ->and(Message::query()->sole()->body)->toBe('أبغى عرض سعر');
});

it('links a chat to an existing contact whatever way the number was typed', function () {
    metaChannel();
    MessagingRoute::query()->create(['tenant_id' => $this->tenant->id, 'external_id' => '1100220033']);

    $contact = $this->actingAs($this->sales)->postJson($this->tenantUrl('api/v1/resource/contact'), ['full_name' => 'خالد', 'whatsapp' => '0551112222'])
        ->assertCreated()->json('data');

    postWebhook(webhookPayload('1100220033', [
        'messages' => [['from' => '966551112222', 'id' => 'wamid.B1', 'timestamp' => (string) now()->timestamp, 'type' => 'image', 'image' => ['id' => 'media-1', 'mime_type' => 'image/jpeg', 'caption' => 'المخطط']]],
    ]))->assertOk();

    $conversation = Conversation::query()->sole();

    expect($conversation->contact_id)->toBe($contact['id'])
        ->and($conversation->lead_id)->toBeNull()
        ->and($conversation->assigned_to)->toBe($this->sales->id)
        ->and(DB::table('crm_leads')->count())->toBe(0)
        ->and($conversation->last_message_preview)->toBe('📷 المخطط');
});

it('rejects webhooks without a valid signature and ignores unknown numbers', function () {
    metaChannel();
    MessagingRoute::query()->create(['tenant_id' => $this->tenant->id, 'external_id' => '1100220033']);

    $payload = webhookPayload('1100220033', [
        'messages' => [['from' => '966500000000', 'id' => 'wamid.X', 'timestamp' => '1', 'type' => 'text', 'text' => ['body' => 'hi']]],
    ]);

    postWebhook($payload, 'wrong-secret')->assertForbidden();
    postWebhook(webhookPayload('999', ['messages' => $payload['entry'][0]['changes'][0]['value']['messages']]))->assertOk();

    expect(Conversation::query()->count())->toBe(0);
});

it('accepts a signature made with a company\'s own Meta app secret', function () {
    metaChannel();
    MessagingRoute::query()->create(['tenant_id' => $this->tenant->id, 'external_id' => '1100220033', 'app_secret' => 'company-secret']);

    postWebhook(webhookPayload('1100220033', [
        'messages' => [['from' => '966500000001', 'id' => 'wamid.C', 'timestamp' => '1', 'type' => 'text', 'text' => ['body' => 'hi']]],
    ]), 'company-secret')->assertOk();

    expect(Conversation::query()->count())->toBe(1);
});

it('sends replies through the Cloud API and tracks delivery', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT1']]])]);

    $channel = metaChannel();
    MessagingRoute::query()->create(['tenant_id' => $this->tenant->id, 'external_id' => '1100220033']);
    $conversation = $channel->conversations()->create(['wa_id' => '966501234567', 'last_inbound_at' => now()->subHour()]);

    $this->actingAs($this->sales)
        ->post($this->tenantUrl("app/inbox/{$conversation->id}/messages"), ['body' => 'أهلاً، أرسلت لك العرض'])
        ->assertRedirect();

    Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://graph.facebook.com/v26.0/1100220033/messages'
        && $request['to'] === '966501234567'
        && $request['text']['body'] === 'أهلاً، أرسلت لك العرض'
        && $request->hasHeader('Authorization', 'Bearer EAAG-test'));

    $message = Message::query()->sole();
    expect($message->status)->toBe('sent')
        ->and($message->external_id)->toBe('wamid.OUT1')
        ->and($message->sent_by)->toBe($this->sales->id)
        ->and($conversation->fresh()->assigned_to)->toBe($this->sales->id); // replying takes the chat

    foreach (['read', 'delivered'] as $status) { // out of order
        postWebhook(webhookPayload('1100220033', ['statuses' => [['id' => 'wamid.OUT1', 'status' => $status, 'timestamp' => '1', 'recipient_id' => '966501234567']]]));
    }

    expect($message->fresh()->status)->toBe('read');
});

it('only allows templates once the 24-hour window has closed', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.T1']]])]);

    $channel = metaChannel();
    $template = $channel->templates()->create(['name' => 'follow_up', 'language' => 'ar', 'body' => 'أهلاً {{1}}، بخصوص {{2}}', 'variables' => 2]);
    $conversation = $channel->conversations()->create(['wa_id' => '966501234567', 'last_inbound_at' => now()->subDays(2), 'assigned_to' => $this->sales->id]);

    $this->actingAs($this->sales)
        ->post($this->tenantUrl("app/inbox/{$conversation->id}/messages"), ['body' => 'مرحبا'])
        ->assertSessionHasErrors('body');

    $this->actingAs($this->sales)
        ->post($this->tenantUrl("app/inbox/{$conversation->id}/messages"), ['template_id' => $template->id, 'params' => ['سارة', 'طلبك']])
        ->assertSessionHasNoErrors();

    Http::assertSent(fn (HttpRequest $request) => $request['type'] === 'template'
        && $request['template']['name'] === 'follow_up'
        && $request['template']['components'][0]['parameters'][1]['text'] === 'طلبك');

    expect(Message::query()->sole()->body)->toBe('أهلاً سارة، بخصوص طلبك');
});

it('records failed sends with the reason from WhatsApp', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.']], 401)]);

    $channel = metaChannel();
    $conversation = $channel->conversations()->create(['wa_id' => '966501234567', 'last_inbound_at' => now()]);

    $this->actingAs($this->admin)
        ->post($this->tenantUrl("app/inbox/{$conversation->id}/messages"), ['body' => 'test'])
        ->assertSessionHas('error');

    expect(Message::query()->sole())->status->toBe('failed')->error->toBe('Invalid OAuth access token.');
});

it('shows sales users their chats and unassigned ones only', function () {
    $channel = metaChannel();
    $mine = $channel->conversations()->create(['wa_id' => '966500000001', 'assigned_to' => $this->sales->id, 'last_message_at' => now()]);
    $free = $channel->conversations()->create(['wa_id' => '966500000002', 'last_message_at' => now()]);
    $other = $channel->conversations()->create(['wa_id' => '966500000003', 'assigned_to' => $this->manager->id, 'last_message_at' => now()]);

    $this->actingAs($this->sales)->get($this->tenantUrl('app/inbox?view=all'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Messaging/Inbox')
            ->has('conversations', 2)
            ->where('can.assign_others', false));

    $this->actingAs($this->sales)->get($this->tenantUrl("app/inbox?c={$other->id}"))->assertNotFound();
    $this->actingAs($this->manager)->get($this->tenantUrl("app/inbox?view=all&c={$other->id}"))
        ->assertInertia(fn (Assert $page) => $page->has('conversations', 3)->where('active.id', $other->id));

    // A sales user can take a free chat but not hand it to someone else.
    $this->actingAs($this->sales)->post($this->tenantUrl("app/inbox/{$free->id}/assign"), ['user_id' => $this->manager->id])->assertForbidden();
    $this->actingAs($this->sales)->post($this->tenantUrl("app/inbox/{$free->id}/assign"), ['user_id' => $this->sales->id])->assertRedirect();
    $this->actingAs($this->manager)->post($this->tenantUrl("app/inbox/{$mine->id}/assign"), ['user_id' => $this->manager->id])->assertRedirect();

    expect($free->fresh()->assigned_to)->toBe($this->sales->id)
        ->and($mine->fresh()->assigned_to)->toBe($this->manager->id);
});

it('opens a chat from a lead and creates a lead from an unknown chat', function () {
    $channel = metaChannel();
    $lead = $this->actingAs($this->sales)->postJson($this->tenantUrl('api/v1/resource/lead'), ['full_name' => 'منى', 'mobile' => '0509998888'])
        ->assertCreated()->json('data');

    $this->actingAs($this->sales)
        ->get($this->tenantUrl("app/inbox/start?doctype=Lead&id={$lead['id']}"))
        ->assertRedirectContains('/app/inbox?view=all&c=');

    $conversation = Conversation::query()->sole();
    expect($conversation)->wa_id->toBe('966509998888')->lead_id->toBe($lead['id'])->assigned_to->toBe($this->sales->id);

    $unknown = $channel->conversations()->create(['wa_id' => '966507777777', 'contact_name' => 'زائر']);
    $this->actingAs($this->sales)->post($this->tenantUrl("app/inbox/{$unknown->id}/lead"))->assertRedirect();

    expect(DB::table('crm_leads')->where('id', $unknown->fresh()->lead_id)->value('full_name'))->toBe('زائر');

    // The lead form offers the WhatsApp button.
    $this->actingAs($this->sales)->get($this->tenantUrl("app/lead/{$lead['id']}"))
        ->assertInertia(fn (Assert $page) => $page->where('schema.actions.0.key', 'whatsapp'));
});

it('sends a signed quote link that opens without signing in', function () {
    metaChannel();
    $org = $this->actingAs($this->sales)->postJson($this->tenantUrl('api/v1/resource/organization'), ['name' => 'شركة النور'])->json('data');
    $contact = $this->actingAs($this->sales)->postJson($this->tenantUrl('api/v1/resource/contact'), ['full_name' => 'هالة', 'mobile' => '0551230000', 'organization_id' => $org['id']])->json('data');
    $quote = $this->actingAs($this->sales)->postJson($this->tenantUrl('api/v1/resource/quote'), [
        'organization_id' => $org['id'],
        'contact_id' => $contact['id'],
        'items' => [['description' => 'تركيب', 'qty' => 1, 'rate' => 1000]],
    ])->assertCreated()->json('data');

    $location = $this->actingAs($this->sales)
        ->get($this->tenantUrl("app/inbox/start?doctype=Quote&id={$quote['id']}"))
        ->assertRedirect()
        ->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    preg_match('~https?://\S+~', $query['draft'], $link);

    expect($query['draft'])->toContain($quote['number'])->toContain('1,150.00')
        ->and(Conversation::query()->sole()->wa_id)->toBe('966551230000');

    auth()->logout();
    $this->get($link[0])->assertOk()->assertSee($quote['number'])->assertDontSee('رجوع');
    $this->get(preg_replace('/signature=\w+/', 'signature=bad', $link[0]))->assertForbidden();
});

it('lets the system manager connect a number and try the demo channel', function () {
    $this->actingAs($this->sales)->get($this->tenantUrl('app/settings/whatsapp'))->assertForbidden();

    $this->actingAs($this->admin)->put($this->tenantUrl('app/settings/whatsapp'), [
        'name' => 'تجريبي', 'driver' => 'fake', 'default_country_code' => '966', 'auto_create_lead' => true, 'is_active' => true,
    ])->assertSessionHasNoErrors();

    $channel = Channel::query()->sole();
    expect($channel->templates()->count())->toBe(3);

    $this->actingAs($this->admin)->post($this->tenantUrl('app/settings/whatsapp/simulate'), [
        'phone' => '0501112233', 'name' => 'عميل تجريبي', 'body' => 'السلام عليكم',
    ])->assertSessionHasNoErrors();

    $conversation = Conversation::query()->sole();
    expect($conversation->wa_id)->toBe('966501112233')->and($conversation->lead_id)->not->toBeNull();

    // Demo replies never leave the server.
    Http::fake();
    $this->actingAs($this->admin)->post($this->tenantUrl("app/inbox/{$conversation->id}/messages"), ['body' => 'وعليكم السلام']);
    Http::assertNothingSent();
    expect(Message::query()->where('direction', 'out')->sole()->status)->toBe('delivered');

    // Switching to Meta needs the token and registers the number for the webhook.
    $this->actingAs($this->admin)->put($this->tenantUrl('app/settings/whatsapp'), [
        'name' => 'المبيعات', 'driver' => 'meta', 'phone_number_id' => '123456', 'waba_id' => '777', 'default_country_code' => '966',
    ])->assertSessionHasErrors('access_token');

    $this->actingAs($this->admin)->put($this->tenantUrl('app/settings/whatsapp'), [
        'name' => 'المبيعات', 'driver' => 'meta', 'phone_number_id' => '123456', 'waba_id' => '777', 'access_token' => 'EAAG', 'app_secret' => 's3cret', 'default_country_code' => '966',
    ])->assertSessionHasNoErrors();

    $route = MessagingRoute::query()->sole();
    expect($route->tenant_id)->toBe($this->tenant->id)
        ->and($route->app_secret)->toBe('s3cret')
        ->and($channel->fresh()->access_token)->toBe('EAAG');

    // Another company cannot claim the same number.
    $other = $this->createTenant();
    tenancy()->initialize($other);
    $otherAdmin = $this->userWithRole(Roles::SYSTEM_MANAGER);
    $this->actingAs($otherAdmin)->put($this->tenantUrl('app/settings/whatsapp', $other->domains()->value('domain')), [
        'name' => 'x', 'driver' => 'meta', 'phone_number_id' => '123456', 'waba_id' => '1', 'access_token' => 'y', 'default_country_code' => '20',
    ])->assertSessionHasErrors('phone_number_id');
});

it('syncs approved templates from the WhatsApp Business Account', function () {
    Http::fake(['graph.facebook.com/v26.0/5500660077/message_templates*' => Http::response(['data' => [
        ['name' => 'order_update', 'language' => 'ar', 'status' => 'APPROVED', 'category' => 'UTILITY', 'components' => [
            ['type' => 'HEADER', 'format' => 'TEXT', 'text' => 'تحديث'],
            ['type' => 'BODY', 'text' => 'طلبك {{1}} أصبح {{2}}'],
        ]],
        ['name' => 'promo', 'language' => 'en', 'status' => 'REJECTED', 'components' => []],
    ]])]);

    $channel = metaChannel();

    $this->actingAs($this->admin)->post($this->tenantUrl('app/settings/whatsapp/templates'))->assertSessionHas('success');

    $template = $channel->templates()->where('name', 'order_update')->sole();
    expect($template->body)->toBe('طلبك {{1}} أصبح {{2}}')
        ->and($template->variables)->toBe(2)
        ->and($channel->templates()->where('name', 'promo')->value('status'))->toBe('REJECTED');

    // Only approved ones are offered in the inbox.
    $this->actingAs($this->admin)->get($this->tenantUrl('app/inbox'))
        ->assertInertia(fn (Assert $page) => $page->has('templates', 1)->where('templates.0.name', 'order_update'));
});
