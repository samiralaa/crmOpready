<?php

declare(strict_types=1);

namespace Modules\Messaging\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Modules\Messaging\Models\Channel;
use Modules\Messaging\Models\MessagingRoute;
use Modules\Messaging\Services\InboundProcessor;
use Modules\Platform\Models\Tenant;
use Throwable;

/**
 * The single WhatsApp webhook for the whole platform (central domain).
 * Each change in the payload belongs to one phone number; the phone number
 * tells us which company's database to open.
 */
class WebhookController
{
    /**
     * Meta's one-time check when the webhook URL is saved.
     */
    public function verify(Request $request): Response
    {
        $token = (string) config('services.whatsapp.verify_token');

        if ($token !== ''
            && $request->query('hub_mode') === 'subscribe'
            && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request, InboundProcessor $processor): Response
    {
        $raw = $request->getContent();
        $payload = json_decode($raw, true);

        if (! is_array($payload) || ($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return response('Ignored', 200);
        }

        $changes = [];

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $phoneNumberId = (string) ($change['value']['metadata']['phone_number_id'] ?? '');

                if (($change['field'] ?? null) === 'messages' && $phoneNumberId !== '') {
                    $changes[] = [$phoneNumberId, (array) $change['value']];
                }
            }
        }

        $routes = MessagingRoute::query()
            ->whereIn('external_id', array_unique(array_column($changes, 0)))
            ->get()
            ->keyBy('external_id');

        if (! $this->signatureValid($request, $raw, $routes->pluck('app_secret')->filter()->all())) {
            return response('Invalid signature', 403);
        }

        foreach ($changes as [$phoneNumberId, $value]) {
            $route = $routes->get($phoneNumberId);
            $tenant = $route ? Tenant::find($route->tenant_id) : null;

            if ($tenant === null) {
                Log::info('WhatsApp webhook for an unknown number', ['phone_number_id' => $phoneNumberId]);

                continue;
            }

            tenancy()->initialize($tenant);

            try {
                $channel = Channel::query()->where('phone_number_id', $phoneNumberId)->where('is_active', true)->first();

                if ($channel !== null) {
                    $processor->process($channel, $value);
                }
            } catch (Throwable $e) {
                // Answer 200 anyway: the error is ours, and Meta retrying
                // the same payload for days would not fix it.
                report($e);
            } finally {
                tenancy()->end();
            }
        }

        return response('OK', 200);
    }

    /**
     * X-Hub-Signature-256 is an HMAC of the raw body with the Meta app secret:
     * the platform's app, or a company's own app.
     *
     * @param  list<string>  $routeSecrets
     */
    private function signatureValid(Request $request, string $raw, array $routeSecrets): bool
    {
        $header = (string) $request->header('X-Hub-Signature-256');

        if (! str_starts_with($header, 'sha256=')) {
            return false;
        }

        $secrets = array_filter([(string) config('services.whatsapp.app_secret'), ...$routeSecrets]);

        foreach ($secrets as $secret) {
            if (hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $header)) {
                return true;
            }
        }

        return false;
    }
}
