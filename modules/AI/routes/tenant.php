<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\AI\Http\Controllers\InsightController;

// Included inside the tenant + auth middleware group (routes/tenant.php).

Route::post('/app/inbox/{id}/insight', [InsightController::class, 'store'])
    ->whereNumber('id')
    ->middleware('throttle:20,1')
    ->name('ai.insight');
