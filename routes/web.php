<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
| Central routes: only reachable on the central domains (CENTRAL_DOMAINS).
| Tenant routes are in routes/tenant.php.
*/

foreach (config('tenancy.central_domains') as $domain) {
    Route::domain($domain)->group(function (): void {
        Route::get('/', fn () => response()->json([
            'app' => config('app.name'),
            'message' => 'Open your company domain (e.g. demo.localhost) to sign in.',
        ]))->name('central.home');
    });
}
