<?php

use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use QalamPortal\Http\PortalController;

$routes = function () {
    Route::withoutMiddleware('web')->middleware('frontend')->get('/portal', [PortalController::class, 'index'])->name('index');
};

Route::name('qalam-portal.')->group($routes);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-portal.localized.')->group($routes);

Route::withoutMiddleware('web')->middleware(['frontend', 'throttle:30,1'])->prefix('qalam-portal')->name('qalam-portal.')->group(function () {
    Route::get('/quotation/{id}', [PortalController::class, 'quotation'])->whereNumber('id')->name('quotation');
    Route::get('/invoice/{id}', [PortalController::class, 'invoice'])->whereNumber('id')->name('invoice');
    Route::get('/file/{id}', [PortalController::class, 'file'])->whereNumber('id')->name('file');
});
