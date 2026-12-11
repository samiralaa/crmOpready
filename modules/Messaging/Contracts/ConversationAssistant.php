<?php

declare(strict_types=1);

namespace Modules\Messaging\Contracts;

use Modules\Messaging\Models\Conversation;

/**
 * Optional helper shown beside a chat (the AI module provides one). The
 * inbox works without it.
 */
interface ConversationAssistant
{
    public function enabled(): bool;

    /**
     * The latest analysis of the chat, ready for the screen, or null.
     *
     * @return array<string, mixed>|null
     */
    public function latest(Conversation $conversation): ?array;
}
