<?php

declare(strict_types=1);

use App\Http\Controllers\Api\PortalController;
use App\Http\Controllers\Api\PurchaseOrderController;
use App\Http\Controllers\Api\RunController;
use App\Http\Controllers\Api\TelemetryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
| One internal-facing surface (`/v1`) and one tenant-facing surface
| (`/v1/intake`) — split because the intake endpoint accepts idempotency
| keys and has different rate limits.
*/

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function (): void {

    // Portals (configured supplier sites)
    Route::get   ('/portals',              [PortalController::class, 'index'])->name('portals.index');
    Route::post  ('/portals',              [PortalController::class, 'store'])->name('portals.store');
    Route::get   ('/portals/{portal}',     [PortalController::class, 'show'])->name('portals.show');
    Route::get   ('/portals/{portal}/health', [PortalController::class, 'health'])->name('portals.health');

    // Runs (executions of a workflow against a single purchase order)
    Route::get   ('/runs',                 [RunController::class, 'index'])->name('runs.index');
    Route::get   ('/runs/{run}',           [RunController::class, 'show'])->name('runs.show');
    Route::post  ('/runs/{run}/retry',     [RunController::class, 'retry'])->name('runs.retry')
                                          ->middleware('throttle:5,1');
    Route::post  ('/runs/{run}/escalate',  [RunController::class, 'escalate'])->name('runs.escalate');

    // Telemetry (cost rollups, success rates, per-portal health)
    Route::get   ('/telemetry/costs',      [TelemetryController::class, 'costs'])->name('telemetry.costs');
    Route::get   ('/telemetry/runs',       [TelemetryController::class, 'runs'])->name('telemetry.runs');
});

/*
| Tenant intake — bearer-authed, idempotent. This is what a customer ERP
| calls. Different middleware stack: higher rate limit, idempotency
| header enforced.
*/
Route::middleware(['auth:sanctum', 'throttle:tenant-intake'])
    ->prefix('v1/intake')
    ->group(function (): void {
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'submit'])
            ->name('intake.po.submit');
    });

Route::get('/health', fn () => ['status' => 'ok', 'time' => now()->toIso8601String()]);
