<?php

declare(strict_types=1);

namespace Modules\Messaging\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Messaging\Models\Channel;

/**
 * WhatsApp Cloud API (Meta Graph API). Channels with the "fake" driver never
 * leave the server, so a company can try everything before connecting Meta.
 */
class WhatsAppClient
{
    /**
     * @return string the WhatsApp message id (wamid)
     */
    public function sendText(Channel $channel, string $to, string $body): string
    {
        return $this->send($channel, [
            'to' => $to,
            'type' => 'text',
            'text' => ['body' => $body, 'preview_url' => true],
        ]);
    }

    /**
     * @param  list<string>  $params  values for {{1}}, {{2}}... in the template body
     */
    public function sendTemplate(Channel $channel, string $to, string $name, string $language, array $params): string
    {
        $template = ['name' => $name, 'language' => ['code' => $language]];

        if ($params !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(fn (string $value) => ['type' => 'text', 'text' => $value], $params),
            ]];
        }

        return $this->send($channel, ['to' => $to, 'type' => 'template', 'template' => $template]);
    }

    /**
     * Approved templates of the channel's WhatsApp Business Account.
     *
     * @return list<array{name: string, language: string, category: string|null, status: string, body: string|null}>
     */
    public function templates(Channel $channel): array
    {
        if ($channel->isFake()) {
            return [
                ['name' => 'welcome', 'language' => 'ar', 'category' => 'UTILITY', 'status' => 'APPROVED', 'body' => 'أهلاً {{1}}، شكراً لتواصلك مع {{2}}. سنرد عليك في أقرب وقت.'],
                ['name' => 'follow_up', 'language' => 'ar', 'category' => 'UTILITY', 'status' => 'APPROVED', 'body' => 'أهلاً {{1}}، نود متابعة طلبك معك. ما الوقت المناسب للتواصل؟'],
                ['name' => 'quote_ready', 'language' => 'ar', 'category' => 'UTILITY', 'status' => 'APPROVED', 'body' => 'أهلاً {{1}}، عرض السعر {{2}} جاهز ويمكنك الاطلاع عليه من هنا: {{3}}'],
            ];
        }

        $response = $this->request($channel)
            ->get($this->url((string) $channel->waba_id.'/message_templates'), [
                'fields' => 'name,language,status,category,components',
                'limit' => 200,
            ]);

        $this->ensureSuccessful($response);

        $data = $response->json('data');
        $templates = [];

        foreach (is_array($data) ? $data : [] as $template) {
            if (! is_array($template) || ! isset($template['name'], $template['language'])) {
                continue;
            }

            $body = null;

            foreach ((array) ($template['components'] ?? []) as $component) {
                if (is_array($component) && ($component['type'] ?? null) === 'BODY') {
                    $body = isset($component['text']) ? (string) $component['text'] : null;
                }
            }

            $templates[] = [
                'name' => (string) $template['name'],
                'language' => (string) $template['language'],
                'category' => isset($template['category']) ? (string) $template['category'] : null,
                'status' => (string) ($template['status'] ?? 'APPROVED'),
                'body' => $body,
            ];
        }

        return $templates;
    }

    /**
     * Downloads a received image, document, audio or video.
     *
     * @return array{content: string, mime: string}
     */
    public function media(Channel $channel, string $mediaId): array
    {
        if ($channel->isFake()) {
            throw new WhatsAppException('The demo channel has no media to download.');
        }

        $meta = $this->request($channel)->get($this->url($mediaId));
        $this->ensureSuccessful($meta);

        $file = $this->request($channel)->get((string) $meta->json('url'));
        $this->ensureSuccessful($file);

        return ['content' => $file->body(), 'mime' => (string) ($meta->json('mime_type') ?? $file->header('Content-Type'))];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(Channel $channel, array $payload): string
    {
        if ($channel->isFake()) {
            return 'wamid.demo.'.Str::uuid();
        }

        $response = $this->request($channel)->post(
            $this->url((string) $channel->phone_number_id.'/messages'),
            ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', ...$payload],
        );

        $this->ensureSuccessful($response);

        return (string) $response->json('messages.0.id');
    }

    private function request(Channel $channel): PendingRequest
    {
        if (empty($channel->access_token)) {
            throw new WhatsAppException(__('messaging.errors.not_configured'));
        }

        return Http::withToken((string) $channel->access_token)->acceptJson()->timeout(20);
    }

    private function url(string $path): string
    {
        return 'https://graph.facebook.com/'.config('services.whatsapp.graph_version', 'v26.0').'/'.ltrim($path, '/');
    }

    private function ensureSuccessful(Response $response): void
    {
        if ($response->failed()) {
            $message = $response->json('error.error_user_msg')
                ?? $response->json('error.message')
                ?? 'WhatsApp API error '.$response->status();

            throw new WhatsAppException((string) $message);
        }
    }
}
