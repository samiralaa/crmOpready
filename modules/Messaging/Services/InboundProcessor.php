<?php

declare(strict_types=1);

namespace Modules\Messaging\Services;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\RecordRepository;
use Modules\Messaging\Events\WhatsAppMessageReceived;
use Modules\Messaging\Models\Channel;
use Modules\Messaging\Models\Conversation;
use Modules\Messaging\Models\Message;

/**
 * Turns one webhook "value" (messages and delivery statuses for a phone
 * number) into conversations and messages, linking each new conversation to
 * an existing contact or lead, or creating a lead.
 */
class InboundProcessor
{
    public function __construct(
        private readonly DocTypeRegistry $registry,
        private readonly RecordRepository $records,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @param  array<string, mixed>  $value  entry[].changes[].value from the webhook
     */
    public function process(Channel $channel, array $value): void
    {
        $names = [];

        foreach ((array) ($value['contacts'] ?? []) as $contact) {
            $names[(string) ($contact['wa_id'] ?? '')] = $contact['profile']['name'] ?? null;
        }

        foreach ((array) ($value['messages'] ?? []) as $message) {
            $this->receive($channel, (array) $message, $names[(string) ($message['from'] ?? '')] ?? null);
        }

        foreach ((array) ($value['statuses'] ?? []) as $status) {
            $this->updateStatus((array) $status);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function receive(Channel $channel, array $data, ?string $profileName): ?Message
    {
        $externalId = (string) ($data['id'] ?? '');

        if ($externalId === '' || Message::query()->where('external_id', $externalId)->exists()) {
            return null; // WhatsApp may deliver the same webhook more than once
        }

        $waId = Phone::normalize((string) ($data['from'] ?? ''), '');
        $sentAt = isset($data['timestamp']) ? Carbon::createFromTimestamp((int) $data['timestamp']) : now();

        [$conversation, $message, $isNew] = DB::transaction(function () use ($channel, $data, $waId, $profileName, $externalId, $sentAt): array {
            $conversation = Conversation::query()->firstOrNew(['channel_id' => $channel->id, 'wa_id' => $waId]);
            $isNew = ! $conversation->exists;

            if ($profileName) {
                $conversation->contact_name = $profileName;
            }

            if ($isNew) {
                $this->link($conversation, $channel, $profileName);
            }

            $type = (string) ($data['type'] ?? 'text');
            [$body, $mediaId, $mime, $fileName] = $this->content($type, $data);

            $message = new Message([
                'direction' => Message::IN,
                'type' => in_array($type, ['text', 'image', 'document', 'audio', 'video', 'location', 'sticker'], true) ? $type : ($body !== null ? 'text' : 'unsupported'),
                'body' => $body,
                'media_id' => $mediaId,
                'media_mime' => $mime,
                'media_name' => $fileName,
                'external_id' => $externalId,
                'status' => 'received',
                'sent_at' => $sentAt,
            ]);

            $conversation->status = Conversation::OPEN;
            $conversation->last_message_at = $sentAt;
            $conversation->last_inbound_at = $sentAt;
            $conversation->unread_count = (int) $conversation->unread_count + 1;
            $conversation->last_message_preview = $message->preview();
            $conversation->save();

            $conversation->messages()->save($message);

            return [$conversation, $message, $isNew];
        });

        $this->events->dispatch(new WhatsAppMessageReceived($conversation, $message, $isNew));

        return $message;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    public function updateStatus(array $status): void
    {
        $message = Message::query()->where('external_id', (string) ($status['id'] ?? ''))->first();
        $new = (string) ($status['status'] ?? '');

        if ($message === null || $new === '') {
            return;
        }

        if ($new === 'failed') {
            $error = $status['errors'][0] ?? [];
            $message->update([
                'status' => 'failed',
                'error' => $error['error_data']['details'] ?? $error['message'] ?? $error['title'] ?? null,
            ]);

            return;
        }

        // Statuses can arrive out of order: never go back (read → delivered).
        if ((Message::STATUS_ORDER[$new] ?? -1) > (Message::STATUS_ORDER[$message->status] ?? -1)) {
            $message->update(['status' => $new]);
        }
    }

    /**
     * Link a new conversation to the customer's contact or lead, creating a
     * lead when the number is unknown (if the channel allows it).
     */
    private function link(Conversation $conversation, Channel $channel, ?string $profileName): void
    {
        $variants = Phone::variants($conversation->wa_id, $channel->default_country_code);

        $contact = DB::table('contacts')
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereIn('mobile', $variants)->orWhereIn('whatsapp', $variants))
            ->orderByDesc('id')
            ->first(['id', 'organization_id', 'owner_id']);

        $lead = DB::table('crm_leads')
            ->whereNull('deleted_at')
            ->whereIn('mobile', $variants)
            ->orderByDesc('id')
            ->first(['id', 'owner_id']);

        if ($contact === null && $lead === null && $channel->auto_create_lead) {
            $lead = $this->createLead($conversation, $channel, $profileName);
        }

        $conversation->contact_id = $contact?->id;
        $conversation->organization_id = $contact?->organization_id;
        $conversation->lead_id = $lead?->id;
        $conversation->assigned_to = $lead->owner_id ?? $contact->owner_id ?? $channel->default_owner_id;
    }

    private function createLead(Conversation $conversation, Channel $channel, ?string $profileName): ?object
    {
        $actor = $channel->defaultOwner ?? User::role(Roles::SYSTEM_MANAGER)->where('is_active', true)->orderBy('id')->first();

        if ($actor === null) {
            return null;
        }

        try {
            $lead = $this->records->create($this->registry->get('Lead'), $actor, [
                'full_name' => $profileName ?: '+'.$conversation->wa_id,
                'mobile' => '+'.$conversation->wa_id,
                'source' => 'whatsapp',
                'status' => 'new',
            ]);
        } catch (ValidationException $e) {
            Log::warning('WhatsApp: could not create a lead', ['wa_id' => $conversation->wa_id, 'errors' => $e->errors()]);

            return null;
        }

        return (object) ['id' => $lead->getKey(), 'owner_id' => $lead->getAttribute('owner_id')];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string|null, 1: string|null, 2: string|null, 3: string|null} body, media id, mime type, file name
     */
    private function content(string $type, array $data): array
    {
        $part = (array) ($data[$type] ?? []);

        return match ($type) {
            'text' => [$part['body'] ?? null, null, null, null],
            'image', 'video', 'audio', 'sticker' => [$part['caption'] ?? null, $part['id'] ?? null, $part['mime_type'] ?? null, null],
            'document' => [$part['caption'] ?? null, $part['id'] ?? null, $part['mime_type'] ?? null, $part['filename'] ?? null],
            'location' => [trim(($part['name'] ?? '').' '.($part['latitude'] ?? '').','.($part['longitude'] ?? '')), null, null, null],
            'button' => [$part['text'] ?? null, null, null, null],
            'interactive' => [$part['button_reply']['title'] ?? $part['list_reply']['title'] ?? null, null, null, null],
            default => [null, null, null, null],
        };
    }
}
