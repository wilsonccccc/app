<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Landing\PricingController;
use App\Http\Middleware\RecordUserActivity;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.health');
Route::get('/pricing', PricingController::class)->name('api.pricing');

/**
 * Deliberately stateless: no `web` group here.
 *
 * These routes are a second mount of shared.php for token clients; the Inertia
 * app gets its own mount in web.php, so route sharing does not depend on this
 * group's middleware. Including `web` started a session and, with it, CSRF
 * validation — which a bearer-token caller can never satisfy, so every write
 * answered 419 while reads passed. It also ran HandleInertiaRequests, and its
 * share payload, on every API request.
 *
 * Sanctum's statefulApi() still applies session and CSRF to requests that
 * arrive from a configured stateful domain, so a cookie-authenticated SPA
 * remains supported. SubstituteBindings comes from the `api` group itself.
 */
Route::middleware(['auth:sanctum', 'throttle:api', RecordUserActivity::class, 'plan'])->name('api.')->group(function () {
    require __DIR__.'/shared.php';
});
