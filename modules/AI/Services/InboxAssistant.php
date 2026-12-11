<?php

declare(strict_types=1);

namespace Modules\AI\Services;

use Modules\AI\Models\ConversationInsight;
use Modules\Messaging\Contracts\ConversationAssistant;
use Modules\Messaging\Models\Conversation;

class InboxAssistant implements ConversationAssistant
{
    public function enabled(): bool
    {
        return ConversationAnalyzer::enabled();
    }

    public function latest(Conversation $conversation): ?array
    {
        return ConversationInsight::query()
            ->where('conversation_id', $conversation->id)
            ->latest('id')
            ->first()
            ?->present();
    }
}
