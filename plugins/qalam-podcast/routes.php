<?php

use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use QalamPodcast\Http\PodcastController;

Route::get('/podcast/feed.xml', [PodcastController::class, 'feed'])->name('qalam-podcast.feed');

$routes = function () {
    Route::withoutMiddleware('web')->middleware('frontend')->get('/podcast', [PodcastController::class, 'index'])->name('index');
    Route::withoutMiddleware('web')->middleware('frontend')->get('/podcast/{slug}', [PodcastController::class, 'show'])->where('slug', '[^/]+')->name('show');
};

Route::name('qalam-podcast.')->group($routes);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-podcast.localized.')->group($routes);
