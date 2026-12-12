<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamPopups\Http\PopupController;

Route::withoutMiddleware(['web', ValidateCsrfToken::class])->prefix('qalam-popups')->group(function () {
    Route::post('/event', [PopupController::class, 'event'])->name('qalam-popups.event');
    Route::post('/lead', [PopupController::class, 'lead'])->name('qalam-popups.lead');
});
