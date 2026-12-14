<?php

use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use QalamLoyalty\Http\LoyaltyController;

Route::withoutMiddleware('web')->middleware('frontend')->get('/loyalty/r/{code}', [LoyaltyController::class, 'invite'])->where('code', '[A-Za-z0-9]{8}')->middleware('throttle:30,1')->name('qalam-loyalty.invite');

$routes = function () {
    Route::withoutMiddleware('web')->middleware('frontend')->get('/loyalty', [LoyaltyController::class, 'page'])->name('page');
};

Route::name('qalam-loyalty.')->group($routes);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-loyalty.localized.')->group($routes);
