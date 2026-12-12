<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamSocialLogin\Http\SignInController;

$providers = ['google', 'microsoft', 'apple'];

Route::middleware('throttle:20,1')->group(function () use ($providers) {
    Route::get('/auth/{provider}/callback', [SignInController::class, 'callback'])->whereIn('provider', $providers)->name('qalam-social-login.callback');
    Route::get('/auth/{provider}/{audience}', [SignInController::class, 'redirect'])->whereIn('provider', $providers)->whereIn('audience', ['member', 'admin'])->name('qalam-social-login.redirect');
});

Route::withoutMiddleware(['web', ValidateCsrfToken::class])->middleware('throttle:20,1,qalam-social-login-apple')->post('/auth/apple/callback', [SignInController::class, 'applePost'])->name('qalam-social-login.apple-post');
