<?php

use App\Http\Controllers\Api\V1\DataController;
use App\Http\Controllers\Api\V1\DocsController;
use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Support\Facades\Route;

/*
 | The read-only API, on each centre's own address: https://{centre}.ttmed.app/api/v1/…
 | Registered in bootstrap/app.php with no session, cookies or CSRF: callers prove who they are
 | with OAuth 2.0 client credentials. ApiRequest finds the centre from the host name only.
 */

Route::get('/docs', [DocsController::class, 'docs'])->name('api.docs');
Route::get('/openapi.json', [DocsController::class, 'openapi'])->name('api.openapi');

Route::post('/oauth/token', [TokenController::class, 'token'])->name('api.token');
Route::post('/oauth/revoke', [TokenController::class, 'revoke'])->middleware('throttle:60,1')->name('api.revoke');

Route::middleware('api.auth')->get('/me', [DataController::class, 'me'])->name('api.me');
Route::middleware('api.auth:patients')->group(function () {
    Route::get('/patients', [DataController::class, 'patients'])->name('api.patients');
    Route::get('/patients/{id}', [DataController::class, 'patient'])->where('id', 'pat_[a-z0-9]{26}')->name('api.patient');
});
Route::middleware('api.auth:appointments')->get('/appointments', [DataController::class, 'appointments'])->name('api.appointments');
Route::middleware('api.auth:visits')->get('/visits', [DataController::class, 'visits'])->name('api.visits');
Route::middleware('api.auth:prescriptions')->get('/prescriptions', [DataController::class, 'prescriptions'])->name('api.prescriptions');
Route::middleware('api.auth:labs')->get('/lab-results', [DataController::class, 'labs'])->name('api.labs');
Route::middleware('api.auth:billing')->group(function () {
    Route::get('/invoices', [DataController::class, 'invoices'])->name('api.invoices');
    Route::get('/payments', [DataController::class, 'payments'])->name('api.payments');
});
Route::middleware('api.auth:reference')->group(function () {
    Route::get('/branches', [DataController::class, 'branchesList'])->name('api.branches');
    Route::get('/doctors', [DataController::class, 'doctors'])->name('api.doctors');
    Route::get('/services', [DataController::class, 'services'])->name('api.services');
});

Route::fallback(fn () => \App\Api\ApiResponse::error('not_found', 'There is no such endpoint. See /api/v1/docs.', 404));
