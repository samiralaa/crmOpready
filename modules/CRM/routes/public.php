<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\CRM\Http\Controllers\QuotePrintController;

// Included inside the tenant middleware group, without sign-in (routes/tenant.php).

Route::get('/share/quote/{id}', [QuotePrintController::class, 'shared'])
    ->whereNumber('id')
    ->middleware(['signed', 'throttle:60,1'])
    ->name('crm.quote.shared');
