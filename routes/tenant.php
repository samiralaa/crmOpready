<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\Auth\LoginController;
use Modules\Core\Http\Controllers\Auth\PasswordController;
use Modules\Core\Http\Controllers\WorkspaceController;
use Modules\Core\Support\Workspace;
use Modules\DocType\Http\Controllers\ImportController;
use Modules\DocType\Http\Controllers\ResourceController;
use Modules\DocType\Http\Controllers\ViewController;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
| Tenant routes: every request here runs against the tenant's own database,
| resolved from the request's domain.
*/

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [LoginController::class, 'show'])->name('login');
        Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1');

        Route::get('/forgot-password', [PasswordController::class, 'forgot'])->name('password.request');
        Route::post('/forgot-password', [PasswordController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
        Route::get('/reset-password/{token}', [PasswordController::class, 'edit'])->name('password.reset');
        Route::post('/reset-password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
    });

    // Module pages reachable without sign-in (e.g. signed links shared with customers)
    foreach (glob(base_path('modules/*/routes/public.php')) ?: [] as $moduleRoutes) {
        require $moduleRoutes;
    }

    Route::middleware('auth')->group(function (): void {
        Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

        Route::redirect('/', '/app');
        Route::get('/app', WorkspaceController::class)->name('workspace');

        // Workspace pages (/app/sales ...), registered before the DocType
        // routes so a workspace key never reaches the DocType screens.
        $workspaces = app(Workspace::class)->keys();

        if ($workspaces !== []) {
            Route::get('/app/{workspaceKey}', WorkspaceController::class)
                ->whereIn('workspaceKey', $workspaces)
                ->name('workspace.show');
        }

        // Module screens (inbox, reports, print views, settings...), before the
        // DocType screens so /app/inbox never reaches the {doctype} routes.
        foreach (glob(base_path('modules/*/routes/tenant.php')) ?: [] as $moduleRoutes) {
            require $moduleRoutes;
        }

        // Screens generated from DocType definitions
        Route::prefix('app/{doctype}')->name('doctype.')->group(function (): void {
            Route::get('/', [ViewController::class, 'index'])->name('index');
            Route::get('/new', [ViewController::class, 'create'])->name('create');
            Route::get('/kanban', [ViewController::class, 'kanban'])->name('kanban');
            Route::get('/import', [ImportController::class, 'show'])->name('import');
            Route::post('/import', [ImportController::class, 'store'])->middleware('throttle:120,1')->name('import.store');
            Route::post('/', [ViewController::class, 'store'])->name('store');
            Route::get('/{id}', [ViewController::class, 'edit'])->whereNumber('id')->name('edit');
            Route::put('/{id}', [ViewController::class, 'update'])->whereNumber('id')->name('update');
            Route::delete('/{id}', [ViewController::class, 'destroy'])->whereNumber('id')->name('destroy');
        });

        // Unified REST API. Session auth for now; scoped API keys come later.
        Route::prefix('api/v1/resource/{doctype}')->name('api.resource.')->group(function (): void {
            Route::get('/', [ResourceController::class, 'index'])->name('index');
            Route::post('/', [ResourceController::class, 'store'])->name('store');
            Route::get('/{id}', [ResourceController::class, 'show'])->whereNumber('id')->name('show');
            Route::put('/{id}', [ResourceController::class, 'update'])->whereNumber('id')->name('update');
            Route::delete('/{id}', [ResourceController::class, 'destroy'])->whereNumber('id')->name('destroy');
        });
    });
});
