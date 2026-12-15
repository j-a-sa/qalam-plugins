<?php

use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamContracts\Http\ContractController;

$routes = function () {
    Route::withoutMiddleware('web')->middleware('frontend')->get('/contract/{reference}', [ContractController::class, 'show'])->where('reference', 'K-[A-Z0-9]{8}')->name('show');
};

Route::name('qalam-contracts.')->group($routes);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-contracts.localized.')->group($routes);

Route::prefix('qalam-contracts')->withoutMiddleware([ValidateCsrfToken::class])->group(function () {
    Route::post('/sign/{reference}', [ContractController::class, 'sign'])->where('reference', 'K-[A-Z0-9]{8}')->middleware('throttle:10,10')->name('qalam-contracts.sign');
    Route::post('/decline/{reference}', [ContractController::class, 'decline'])->where('reference', 'K-[A-Z0-9]{8}')->middleware('throttle:10,10')->name('qalam-contracts.decline');
});

Route::get('/qalam-contracts/pdf/{reference}', [ContractController::class, 'pdf'])->where('reference', 'K-[A-Z0-9]{8}')->middleware('throttle:30,1')->name('qalam-contracts.pdf');
