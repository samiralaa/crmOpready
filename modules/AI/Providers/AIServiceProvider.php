<?php

declare(strict_types=1);

namespace Modules\AI\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\AI\Contracts\LanguageModel;
use Modules\AI\Services\AnthropicModel;
use Modules\AI\Services\DemoModel;
use Modules\AI\Services\InboxAssistant;
use Modules\Messaging\Contracts\ConversationAssistant;

class AIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // AI_DRIVER=anthropic uses Claude; demo works offline; off hides AI.
        $this->app->bind(LanguageModel::class, fn () => match (config('services.ai.driver')) {
            'anthropic' => new AnthropicModel,
            default => new DemoModel,
        });

        $this->app->bind(ConversationAssistant::class, InboxAssistant::class);
    }
}
