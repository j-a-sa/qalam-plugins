<?php

use App\Plugins\PluginManager;
use Illuminate\Support\Facades\Route;
use QalamListings\Http\ListingsController;

$base = app(PluginManager::class)->instance('qalam-listings')?->base() ?? 'listings';

Route::withoutMiddleware('web')->middleware('frontend')->group(function () use ($base) {
    Route::get('/'.$base, [ListingsController::class, 'index'])->name('qalam-listings.index');
    Route::get('/'.$base.'/{slug}', [ListingsController::class, 'show'])->where('slug', '[\pL\pN\-_]+')->name('qalam-listings.show');
});
