<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamAbTesting\Http\BeaconController;

Route::withoutMiddleware(['web', ValidateCsrfToken::class])->middleware('throttle:120,1')->prefix('qalam-ab')->group(function () {
    Route::post('/view', [BeaconController::class, 'view'])->name('qalam-ab-testing.view');
    Route::post('/convert', [BeaconController::class, 'convert'])->name('qalam-ab-testing.convert');
});
