<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamPayments\Http\PaymentController;

Route::withoutMiddleware('web')->middleware(['frontend', 'throttle:30,1,qalam-payments'])->prefix('payments')->group(function () {
    Route::get('/pay/{number}', [PaymentController::class, 'pay'])->where('number', 'QS-\d{4}-\d+')->name('qalam-payments.pay');
    Route::get('/return/{uuid}', [PaymentController::class, 'back'])->whereUuid('uuid')->name('qalam-payments.return');
});

Route::withoutMiddleware(['web', ValidateCsrfToken::class])->middleware('throttle:120,1,qalam-payments-webhook')->prefix('payments')->group(function () {
    Route::post('/webhook/{gateway}', [PaymentController::class, 'webhook'])->whereIn('gateway', ['moyasar', 'tap', 'geidea'])->name('qalam-payments.webhook');
});
