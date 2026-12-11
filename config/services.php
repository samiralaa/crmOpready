<?php

declare(strict_types=1);

return [

    /*
    | WhatsApp Cloud API (Meta). One webhook URL serves every company:
    |   https://<central domain>/webhooks/whatsapp
    | verify_token: what you type in Meta's webhook settings.
    | app_secret: the Meta app's secret, used to check webhook signatures
    |   (a company that uses its own Meta app stores its secret on its channel).
    */
    'whatsapp' => [
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v26.0'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
    ],

    /*
    | AI assistant (summaries, reply suggestions, lead rating in the inbox).
    | driver: anthropic (Claude API), demo (offline keyword rules) or off.
    | Conversations are sent to the provider: mention it in your privacy terms.
    */
    'ai' => [
        'driver' => env('AI_DRIVER', 'demo'),
        'anthropic_key' => env('ANTHROPIC_API_KEY'),
        'anthropic_version' => env('ANTHROPIC_VERSION', '2026-10-21'),
        'model' => env('AI_MODEL', 'claude-haiku-5-5'),
        'timeout' => (int) env('AI_TIMEOUT', 45),
        'daily_limit' => (int) env('AI_DAILY_LIMIT', 300), // analyses per company per day, 0 = no limit
    ],

];
