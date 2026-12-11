<?php

declare(strict_types=1);

namespace Modules\Messaging\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Models\User;
use Modules\Messaging\Models\Channel;
use Modules\Messaging\Models\MessagingRoute;
use Modules\Messaging\Models\WhatsAppTemplate;
use Modules\Messaging\Services\InboundProcessor;
use Modules\Messaging\Services\Phone;
use Modules\Messaging\Services\WhatsAppClient;
use Modules\Messaging\Services\WhatsAppException;

/**
 * Settings → WhatsApp: connect the company's number (or use the demo
 * channel), sync templates, and simulate incoming messages on the demo.
 */
class SettingsController
{
    public function show(Request $request): Response
    {
        $this->authorize($request);

        $channel = Channel::current() ?? Channel::query()->orderBy('id')->first();

        return Inertia::render('Messaging/Settings', [
            'channel' => $channel === null ? null : [
                ...$channel->only(['id', 'name', 'driver', 'phone_number_id', 'display_phone', 'waba_id', 'default_country_code', 'auto_create_lead', 'default_owner_id', 'is_active']),
                'has_token' => ! empty($channel->access_token),
                'has_secret' => ! empty($channel->app_secret),
            ],
            'templates' => $channel === null ? [] : $channel->templates()->orderBy('name')->get(['id', 'name', 'language', 'category', 'status', 'body', 'variables']),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'webhook' => [
                'url' => url('/webhooks/whatsapp'),
                'central_url' => 'https://'.Arr::first((array) config('tenancy.central_domains'), default: 'localhost').'/webhooks/whatsapp',
                'verify_token_set' => (string) config('services.whatsapp.verify_token') !== '',
                'graph_version' => config('services.whatsapp.graph_version'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize($request);

        $channel = Channel::query()->orderBy('id')->first() ?? new Channel(['type' => 'whatsapp']);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'driver' => ['required', Rule::in([Channel::DRIVER_FAKE, Channel::DRIVER_META])],
            'display_phone' => ['nullable', 'string', 'max:32'],
            'phone_number_id' => ['nullable', 'required_if:driver,meta', 'string', 'max:64', 'regex:/^\d+$/', Rule::unique('messaging_channels', 'phone_number_id')->ignore($channel->id)],
            'waba_id' => ['nullable', 'required_if:driver,meta', 'string', 'max:64', 'regex:/^\d+$/'],
            'access_token' => ['nullable', 'string', 'max:1024'],
            'app_secret' => ['nullable', 'string', 'max:255'],
            'default_country_code' => ['required', 'string', 'regex:/^\d{1,4}$/'],
            'auto_create_lead' => ['boolean'],
            'default_owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'is_active' => ['boolean'],
        ]);

        // Secrets are write-only: an empty field keeps the saved value.
        foreach (['access_token', 'app_secret'] as $secret) {
            if (blank($data[$secret] ?? null)) {
                unset($data[$secret]);
            }
        }

        if ($data['driver'] === Channel::DRIVER_META && empty($data['access_token']) && empty($channel->access_token)) {
            throw ValidationException::withMessages(['access_token' => __('messaging.errors.token_required')]);
        }

        if ($data['driver'] === Channel::DRIVER_FAKE) {
            $data['phone_number_id'] = null;
        }

        $this->claimNumber($channel, $data['phone_number_id'] ?? null, $data['app_secret'] ?? null);

        $channel->fill($data)->save();

        if ($channel->templates()->doesntExist()) {
            $this->storeTemplates($channel, app(WhatsAppClient::class));
        }

        return back()->with('success', __('messaging.settings_saved'));
    }

    public function syncTemplates(Request $request, WhatsAppClient $client): RedirectResponse
    {
        $this->authorize($request);

        $channel = Channel::query()->orderBy('id')->firstOrFail();

        try {
            $count = $this->storeTemplates($channel, $client);
        } catch (WhatsAppException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('messaging.templates_synced', ['count' => $count]));
    }

    /**
     * Demo channel only: pretend a customer sent a message.
     */
    public function simulate(Request $request, InboundProcessor $processor): RedirectResponse
    {
        $this->authorize($request);

        $channel = Channel::current();
        abort_if($channel === null || ! $channel->isFake(), 422);

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'name' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
        ]);

        $processor->receive($channel, [
            'id' => 'wamid.demo.in.'.Str::uuid(),
            'from' => Phone::normalize($data['phone'], $channel->default_country_code),
            'timestamp' => (string) now()->timestamp,
            'type' => 'text',
            'text' => ['body' => $data['body']],
        ], $data['name'] ?: null);

        return back()->with('success', __('messaging.simulated'));
    }

    /**
     * Point the platform webhook at this company for this phone number.
     */
    private function claimNumber(Channel $channel, ?string $phoneNumberId, ?string $appSecret): void
    {
        $tenantId = (string) tenant()?->getTenantKey();

        if ($channel->phone_number_id !== null && $channel->phone_number_id !== $phoneNumberId) {
            MessagingRoute::query()->where('tenant_id', $tenantId)->where('external_id', $channel->phone_number_id)->delete();
        }

        if ($phoneNumberId === null) {
            return;
        }

        $route = MessagingRoute::query()->where('external_id', $phoneNumberId)->first();

        if ($route !== null && $route->tenant_id !== $tenantId) {
            throw ValidationException::withMessages(['phone_number_id' => __('messaging.errors.number_taken')]);
        }

        $route ??= new MessagingRoute(['tenant_id' => $tenantId, 'external_id' => $phoneNumberId]);

        if ($appSecret !== null) {
            $route->app_secret = $appSecret;
        }

        $route->save();
    }

    private function storeTemplates(Channel $channel, WhatsAppClient $client): int
    {
        $templates = $client->templates($channel);

        foreach ($templates as $template) {
            WhatsAppTemplate::query()->updateOrCreate(
                ['channel_id' => $channel->id, 'name' => $template['name'], 'language' => $template['language']],
                [
                    'category' => $template['category'],
                    'status' => $template['status'],
                    'body' => $template['body'],
                    'variables' => WhatsAppTemplate::countVariables($template['body']),
                ],
            );
        }

        return count($templates);
    }

    private function authorize(Request $request): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->isSystemManager(), 403);
    }
}
