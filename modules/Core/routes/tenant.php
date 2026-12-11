<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\NotificationController;
use Modules\Core\Http\Controllers\Settings\UserController;

// Included inside the tenant + auth middleware group (routes/tenant.php).

Route::prefix('app/settings/users')->name('settings.users.')->group(function (): void {
    Route::get('/', [UserController::class, 'index'])->name('index');
    Route::get('/new', [UserController::class, 'create'])->name('create');
    Route::post('/', [UserController::class, 'store'])->name('store');
    Route::get('/{id}', [UserController::class, 'edit'])->whereNumber('id')->name('edit');
    Route::put('/{id}', [UserController::class, 'update'])->whereNumber('id')->name('update');
    Route::post('/{id}/invite', [UserController::class, 'invite'])->whereNumber('id')->middleware('throttle:10,1')->name('invite');
});

Route::prefix('app/notifications')->name('notifications.')->group(function (): void {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::post('/read', [NotificationController::class, 'readAll'])->name('read');
    Route::get('/{id}', [NotificationController::class, 'open'])->whereUuid('id')->name('open');
});
