<?php

declare(strict_types=1);

namespace Modules\Messaging\Events;

use Modules\Messaging\Models\Conversation;
use Modules\Messaging\Models\Message;

/**
 * A customer sent a WhatsApp message. Automation rules listen to this.
 */
class WhatsAppMessageReceived
{
    public function __construct(
        public readonly Conversation $conversation,
        public readonly Message $message,
        public readonly bool $isNewConversation,
    ) {}
}
