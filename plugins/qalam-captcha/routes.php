<?php

use Illuminate\Support\Facades\Route;
use QalamCaptcha\Http\CaptchaController;

Route::withoutMiddleware('web')->group(function () {
    Route::get('/qalam-captcha/captcha.js', [CaptchaController::class, 'script'])->name('qalam-captcha.script');
    Route::get('/qalam-captcha/challenge', [CaptchaController::class, 'challenge'])->middleware('throttle:40,1')->name('qalam-captcha.challenge');
});
