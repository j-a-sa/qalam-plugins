<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamNewsletter\Http\NewsletterController;
use QalamNewsletter\Http\TrackingController;

Route::withoutMiddleware([ValidateCsrfToken::class])->prefix('qalam-newsletter')->group(function () {
    Route::post('subscribe', [NewsletterController::class, 'subscribe'])->name('qalam-newsletter.subscribe');
    Route::get('confirm/{token}', [NewsletterController::class, 'confirmForm'])->where('token', '[A-Za-z0-9]+')->name('qalam-newsletter.confirm');
    Route::post('confirm/{token}', [NewsletterController::class, 'confirm'])->where('token', '[A-Za-z0-9]+');
    Route::get('unsubscribe/{token}', [NewsletterController::class, 'unsubscribeForm'])->where('token', '[A-Za-z0-9]+')->name('qalam-newsletter.unsubscribe');
    Route::post('unsubscribe/{token}', [NewsletterController::class, 'unsubscribe'])->where('token', '[A-Za-z0-9]+');
    Route::get('o/{kind}/{ref}/{subscriber}/{signature}.gif', [TrackingController::class, 'open'])
        ->where(['kind' => '[cs]', 'ref' => '[0-9]{1,18}', 'subscriber' => '[0-9]{1,18}', 'signature' => '[0-9a-f]{64}'])->name('qalam-newsletter.open');
    Route::get('c/{kind}/{ref}/{subscriber}/{signature}', [TrackingController::class, 'click'])
        ->where(['kind' => '[cs]', 'ref' => '[0-9]{1,18}', 'subscriber' => '[0-9]{1,18}', 'signature' => '[0-9a-f]{64}'])->name('qalam-newsletter.click');
});
