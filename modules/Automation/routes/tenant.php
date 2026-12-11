<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Automation\Http\Controllers\RuleController;

// Included inside the tenant + auth middleware group (routes/tenant.php).

Route::prefix('app/settings/automation')->name('automation.')->group(function (): void {
    Route::get('/', [RuleController::class, 'index'])->name('index');
    Route::get('/new', [RuleController::class, 'create'])->name('create');
    Route::post('/', [RuleController::class, 'store'])->name('store');
    Route::get('/{id}', [RuleController::class, 'edit'])->whereNumber('id')->name('edit');
    Route::put('/{id}', [RuleController::class, 'update'])->whereNumber('id')->name('update');
    Route::post('/{id}/toggle', [RuleController::class, 'toggle'])->whereNumber('id')->name('toggle');
    Route::delete('/{id}', [RuleController::class, 'destroy'])->whereNumber('id')->name('destroy');
});
