<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamAds\Adsense\Http\AdsTxtController;
use QalamAds\Http\AdController;

Route::withoutMiddleware(['web', ValidateCsrfToken::class])->prefix('qalam-ads')->group(function () {
    Route::get('/c/{id}', [AdController::class, 'click'])->whereNumber('id')->name('qalam-ads.click');
    Route::post('/i', [AdController::class, 'impressions'])->name('qalam-ads.impressions');
});

Route::withoutMiddleware('web')->get('/ads.txt', AdsTxtController::class)->name('qalam-ads.ads-txt');
