<?php

use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use QalamDownloads\Http\DownloadController;

$routes = function () {
    Route::get('/download/{slug}', [DownloadController::class, 'show'])->where('slug', '[^/]+')->name('show');
    Route::post('/download/{slug}', [DownloadController::class, 'unlock'])->where('slug', '[^/]+')->middleware('throttle:20,1')->name('unlock');
    Route::withoutMiddleware('web')->middleware('frontend')->get('/downloads', [DownloadController::class, 'index'])->name('index');
};

Route::name('qalam-downloads.')->group($routes);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-downloads.localized.')->group($routes);
