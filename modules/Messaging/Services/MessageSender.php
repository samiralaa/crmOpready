<?php

declare(strict_types=1);

namespace Modules\Messaging\Services;

use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Messaging\Models\Channel;
use Modules\Messaging\Models\Conversation;
use Modules\Messaging\Models\Message;
use Modules\Messaging\Models\WhatsAppTemplate;

/**
 * Sends WhatsApp messages from users and automation rules, and records them
 * in the conversation whether they went out or failed.
 */
class MessageSender
{
    public function __construct(private readonly WhatsAppClient $client) {}

    /**
     * The conversation for a phone number, created if needed.
     *
     * @param  array<string, int|null>  $links  e.g. lead_id, contact_id, assigned_to (set only when empty)
     */
    public function conversationFor(Channel $channel, string $phone, array $links = []): Conversation
    {
        $waId = Phone::normalize($phone, $channel->default_country_code);

        if (strlen($waId) < 8) {
            throw ValidationException::withMessages(['phone' => __('messaging.errors.bad_phone')]);
        }

        $conversation = Conversation::query()->firstOrNew(['channel_id' => $channel->id, 'wa_id' => $waId]);

        foreach ($links as $column => $value) {
            if ($value !== null && $conversation->getAttribute($column) === null) {
                $conversation->setAttribute($column, $value);
            }
        }

        $conversation->save();

        return $conversation;
    }

    public function sendText(Conversation $conversation, string $text, ?User $by = null): Message
    {
        if (! $conversation->windowOpen()) {
            throw ValidationException::withMessages(['body' => __('messaging.errors.window_closed')]);
        }

        $message = $this->record($conversation, ['type' => 'text', 'body' => $text], $by);

        return $this->dispatch($message, fn (Channel $channel) => $this->client->sendText($channel, $conversation->wa_id, $text));
    }

    /**
     * @param  list<string>  $params
     */
    public function sendTemplate(Conversation $conversation, WhatsAppTemplate $template, array $params, ?User $by = null): Message
    {
        $params = array_values(array_map(fn ($value) => trim((string) $value) === '' ? '-' : (string) $value, $params));

        $message = $this->record($conversation, [
            'type' => 'template',
            'template_name' => $template->name,
            'body' => $template->render($params),
        ], $by);

        return $this->dispatch($message, fn (Channel $channel) => $this->client->sendTemplate(
            $channel,
            $conversation->wa_id,
            $template->name,
            $template->language,
            $params,
        ));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function record(Conversation $conversation, array $attributes, ?User $by): Message
    {
        /** @var Message $message */
        $message = $conversation->messages()->create([
            ...$attributes,
            'direction' => Message::OUT,
            'status' => 'queued',
            'sent_by' => $by?->id,
            'sent_at' => now(),
        ]);

        $conversation->forceFill([
            'status' => Conversation::OPEN,
            'last_message_at' => now(),
            'last_message_preview' => $message->preview(),
        ])->save();

        return $message;
    }

    /**
     * @param  callable(Channel): string  $send
     */
    private function dispatch(Message $message, callable $send): Message
    {
        $channel = $message->conversation->channel;

        try {
            $externalId = $send($channel);
            $message->update([
                'external_id' => $externalId,
                // The demo channel has no delivery webhooks: mark it delivered.
                'status' => $channel->isFake() ? 'delivered' : 'sent',
            ]);
        } catch (WhatsAppException $e) {
            $message->update(['status' => 'failed', 'error' => $e->getMessage()]);
        }

        return $message;
    }
}
