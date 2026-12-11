<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Messaging\Http\Controllers\WebhookController;

// The platform's WhatsApp webhook, on each central domain. No session or
// CSRF: Meta signs every POST (X-Hub-Signature-256).

foreach (config('tenancy.central_domains') as $domain) {
    Route::domain($domain)->prefix('webhooks')->group(function (): void {
        Route::get('/whatsapp', [WebhookController::class, 'verify']);
        Route::post('/whatsapp', [WebhookController::class, 'receive'])->middleware('throttle:600,1');
    });
}
