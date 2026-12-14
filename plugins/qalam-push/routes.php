<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamPush\Http\PushController;

Route::get('/qalam-push/sw.js', [PushController::class, 'worker'])->name('qalam-push.worker');

Route::withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:30,1,qalam-push')->group(function () {
    Route::post('/qalam-push/subscribe', [PushController::class, 'subscribe'])->name('qalam-push.subscribe');
    Route::post('/qalam-push/unsubscribe', [PushController::class, 'unsubscribe'])->name('qalam-push.unsubscribe');
});
