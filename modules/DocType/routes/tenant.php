<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\DocType\Http\Controllers\CustomizeController;

// Included inside the tenant + auth middleware group (routes/tenant.php).

Route::prefix('app/settings/customize')->name('customize.')->group(function (): void {
    Route::get('/', [CustomizeController::class, 'index'])->name('index');
    Route::get('/{doctype}', [CustomizeController::class, 'show'])->name('show');
    Route::post('/{doctype}/fields', [CustomizeController::class, 'storeField'])->name('fields.store');
    Route::put('/{doctype}/fields/{id}', [CustomizeController::class, 'updateField'])->whereNumber('id')->name('fields.update');
    Route::post('/{doctype}/fields/{id}/move', [CustomizeController::class, 'moveField'])->whereNumber('id')->name('fields.move');
    Route::delete('/{doctype}/fields/{id}', [CustomizeController::class, 'destroyField'])->whereNumber('id')->name('fields.destroy');
    Route::put('/{doctype}/standard/{field}', [CustomizeController::class, 'updateStandard'])->name('standard.update');
});
