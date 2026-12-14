<?php

use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamHelpdesk\Http\SupportController;

$routes = function () {
    Route::withoutMiddleware('web')->middleware('frontend')->get('/support', [SupportController::class, 'index'])->name('index');
    Route::withoutMiddleware('web')->middleware('frontend')->get('/support/t/{reference}', [SupportController::class, 'show'])->where('reference', 'T-[A-Z0-9]{6}')->name('show');
};

Route::name('qalam-helpdesk.')->group($routes);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-helpdesk.localized.')->group($routes);

Route::prefix('qalam-helpdesk')->withoutMiddleware([ValidateCsrfToken::class])->group(function () {
    Route::post('/new', [SupportController::class, 'store'])->name('qalam-helpdesk.store');
    Route::post('/lookup', [SupportController::class, 'lookup'])->middleware('throttle:5,10')->name('qalam-helpdesk.lookup');
    Route::post('/reply/{reference}', [SupportController::class, 'reply'])->where('reference', 'T-[A-Z0-9]{6}')->middleware('throttle:20,10')->name('qalam-helpdesk.reply');
    Route::post('/close/{reference}', [SupportController::class, 'close'])->where('reference', 'T-[A-Z0-9]{6}')->middleware('throttle:20,10')->name('qalam-helpdesk.close');
});

Route::get('/qalam-helpdesk/file/{message}', [SupportController::class, 'file'])->whereNumber('message')->middleware('throttle:60,1')->name('qalam-helpdesk.file');
