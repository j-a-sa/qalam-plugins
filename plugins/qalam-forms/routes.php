<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamForms\Http\PaymentController;
use QalamForms\Http\SubmitController;

Route::post('/qalam-forms/{form}', SubmitController::class)
    ->where('form', '[\pL\pN\-_]+')
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('qalam-forms.submit');

Route::get('/qalam-forms/file/{submission}/{field}', [SubmitController::class, 'download'])
    ->whereNumber('submission')->where('field', '[A-Za-z0-9_\-]+')
    ->name('qalam-forms.file');

Route::middleware('throttle:30,1,qalam-forms-pay')->prefix('qalam-forms')->group(function () {
    Route::get('/pay/{submission}', [PaymentController::class, 'pay'])->whereNumber('submission')->name('qalam-forms.pay');
    Route::get('/paid/{uuid}', [PaymentController::class, 'back'])->whereUuid('uuid')->name('qalam-forms.payment.return');
    Route::get('/payment/{submission}', [PaymentController::class, 'result'])->whereNumber('submission')->name('qalam-forms.payment');
});
