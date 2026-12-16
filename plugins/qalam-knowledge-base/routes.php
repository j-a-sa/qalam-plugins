<?php

use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamKnowledgeBase\Http\HelpController;

$routes = function () {
    Route::withoutMiddleware('web')->middleware('frontend')->get('/help', [HelpController::class, 'index'])->name('index');
    Route::withoutMiddleware('web')->middleware('frontend')->get('/help/search', [HelpController::class, 'search'])->name('search');
    Route::withoutMiddleware('web')->middleware('frontend')->get('/help/c/{category}', [HelpController::class, 'category'])->where('category', '[^/]+')->name('category');
    Route::withoutMiddleware('web')->middleware('frontend')->get('/help/{article}', [HelpController::class, 'article'])->where('article', '[^/]+')->name('article');
};

Route::name('qalam-knowledge-base.')->group($routes);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-knowledge-base.localized.')->group($routes);

Route::post('/qalam-knowledge-base/vote/{article}', [HelpController::class, 'vote'])->withoutMiddleware([ValidateCsrfToken::class])->whereNumber('article')->middleware('throttle:20,10')->name('qalam-knowledge-base.vote');
Route::get('/qalam-knowledge-base/suggest', [HelpController::class, 'suggest'])->middleware('throttle:60,1')->name('qalam-knowledge-base.suggest');
