<?php

declare(strict_types=1);

namespace Modules\AI\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\AI\Services\AiException;
use Modules\AI\Services\ConversationAnalyzer;
use Modules\Core\Models\User;
use Modules\Messaging\Models\Conversation;

/**
 * "Analyse" button in the WhatsApp inbox.
 */
class InsightController
{
    public function store(Request $request, ConversationAnalyzer $analyzer, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $conversation = Conversation::query()->visibleTo($user)->findOrFail($id);

        try {
            $analyzer->analyze($conversation, $user, force: $request->boolean('force'));
        } catch (AiException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }
}
