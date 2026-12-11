<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\CRM\Http\Controllers\QuotePrintController;
use Modules\CRM\Http\Controllers\ReportController;

// Included inside the tenant + auth middleware group (routes/tenant.php).

Route::get('/app/reports/sales', [ReportController::class, 'sales'])->name('crm.reports.sales');
Route::get('/app/quote/{id}/print', QuotePrintController::class)->whereNumber('id')->name('crm.quote.print');
