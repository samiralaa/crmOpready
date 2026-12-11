<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Messaging\Http\Controllers\InboxController;
use Modules\Messaging\Http\Controllers\SettingsController;

// Included inside the tenant + auth middleware group (routes/tenant.php).

Route::prefix('app/inbox')->name('inbox.')->group(function (): void {
    Route::get('/', [InboxController::class, 'index'])->name('index');
    Route::get('/start', [InboxController::class, 'start'])->name('start');
    Route::get('/media/{message}', [InboxController::class, 'media'])->whereNumber('message')->name('media');
    Route::post('/{id}/messages', [InboxController::class, 'send'])->whereNumber('id')->middleware('throttle:60,1')->name('send');
    Route::post('/{id}/assign', [InboxController::class, 'assign'])->whereNumber('id')->name('assign');
    Route::post('/{id}/status', [InboxController::class, 'status'])->whereNumber('id')->name('status');
    Route::post('/{id}/lead', [InboxController::class, 'createLead'])->whereNumber('id')->name('lead');
});

Route::prefix('app/settings/whatsapp')->name('settings.whatsapp.')->group(function (): void {
    Route::get('/', [SettingsController::class, 'show'])->name('show');
    Route::put('/', [SettingsController::class, 'update'])->name('update');
    Route::post('/templates', [SettingsController::class, 'syncTemplates'])->name('templates');
    Route::post('/simulate', [SettingsController::class, 'simulate'])->name('simulate');
});
