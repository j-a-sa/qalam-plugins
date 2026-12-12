<?php

use App\Http\Middleware\LanguagePrefix;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use QalamPortfolio\Http\PortfolioController;

$base = app(PluginManager::class)->instance('qalam-portfolio')?->base() ?? 'portfolio';

$routes = function () use ($base) {
    Route::get('/'.$base, [PortfolioController::class, 'index'])->name('index');
    Route::get('/'.$base.'/{slug}', [PortfolioController::class, 'show'])->where('slug', '[\pL\pN\-_]+')->name('show');
};

Route::withoutMiddleware('web')->middleware('frontend')->group(function () use ($routes) {
    Route::name('qalam-portfolio.')->group($routes);
    Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-portfolio.localized.')->group($routes);
});
