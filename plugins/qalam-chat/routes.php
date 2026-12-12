<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamChat\Http\ChatController;

Route::withoutMiddleware(['web', ValidateCsrfToken::class])->prefix('qalam-chat')->group(function () {
    Route::post('/send', [ChatController::class, 'send'])->name('qalam-chat.send');
    Route::post('/poll', [ChatController::class, 'poll'])->middleware('throttle:30,1')->name('qalam-chat.poll');
    Route::post('/handoff', [ChatController::class, 'handoff'])->middleware('throttle:6,1')->name('qalam-chat.handoff');
});
