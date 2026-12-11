<?php

declare(strict_types=1);

return [
    'done' => 'AI rating: :temperature (:score%)',
    'temperature' => [
        'hot' => 'Hot',
        'warm' => 'Warm',
        'cold' => 'Cold',
    ],
    'errors' => [
        'disabled' => 'AI is not enabled on the platform.',
        'no_key' => 'The Anthropic API key is not set in the platform settings (ANTHROPIC_API_KEY).',
        'unreachable' => 'Could not reach the AI service. Try again shortly.',
        'failed' => 'The AI service refused the request: :error',
        'no_answer' => 'The AI service did not return a usable result. Try again.',
        'no_messages' => 'No customer messages to analyse yet.',
        'no_conversation' => 'No WhatsApp conversation with this customer.',
        'limit' => 'Daily analysis limit reached (:limit). It resets tomorrow.',
        'demo_task' => 'Demo mode does not support this request.',
    ],
];
