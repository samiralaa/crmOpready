<?php

declare(strict_types=1);

namespace Modules\Automation\Listeners;

use Modules\Automation\Jobs\RunAutomation;
use Modules\Automation\Models\Rule;
use Modules\Automation\Services\RuleEngine;
use Modules\DocType\Events\DocumentSaved;
use Modules\DocType\Events\StatusChanged;
use Modules\DocType\Support\ImportContext;
use Modules\Messaging\Events\WhatsAppMessageReceived;

/**
 * Finds the rules an event triggers and queues them to run once the change
 * is committed.
 */
class QueueMatchingRules
{
    public function __construct(private readonly RuleEngine $engine) {}

    public function saved(DocumentSaved $event): void
    {
        if (RuleEngine::$running || ImportContext::$quiet || $event->doctype->isChild) {
            return;
        }

        $created = $event->record->wasRecentlyCreated;
        $rules = $created
            ? $this->engine->matching(Rule::CREATED, $event->doctype->name)
            : $this->engine->matching(Rule::UPDATED, $event->doctype->name, changed: array_keys($event->record->getChanges()));

        $this->queue($rules->modelKeys(), $event->doctype->name, (int) $event->record->getKey());
    }

    public function statusChanged(StatusChanged $event): void
    {
        if (RuleEngine::$running || ImportContext::$quiet) {
            return;
        }

        $rules = $this->engine->matching(Rule::STATUS_CHANGED, $event->doctype->name, $event->to);

        $this->queue($rules->modelKeys(), $event->doctype->name, (int) $event->record->getKey());
    }

    public function whatsappReceived(WhatsAppMessageReceived $event): void
    {
        if (RuleEngine::$running) {
            return;
        }

        $rules = $this->engine->matching(Rule::WHATSAPP_RECEIVED, null, $event->isNewConversation ? 'new' : 'any');

        $this->queue($rules->modelKeys(), null, null, $event->conversation->id, [
            'message' => (string) $event->message->body,
            'is_new_conversation' => $event->isNewConversation ? '1' : '0',
        ]);
    }

    /**
     * @param  list<int>  $ruleIds
     * @param  array<string, mixed>  $extra
     */
    private function queue(array $ruleIds, ?string $doctype, ?int $recordId, ?int $conversationId = null, array $extra = []): void
    {
        if ($ruleIds !== []) {
            dispatch(new RunAutomation($ruleIds, $doctype, $recordId, $conversationId, $extra));
        }
    }
}
