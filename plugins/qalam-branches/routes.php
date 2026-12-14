<?php

use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use QalamBranches\Http\BranchController;

$routes = function () {
    Route::withoutMiddleware('web')->middleware('frontend')->get('/branches', [BranchController::class, 'index'])->name('index');
    Route::withoutMiddleware('web')->middleware('frontend')->get('/branches/{slug}', [BranchController::class, 'show'])->where('slug', '[^/]+')->name('show');
};

Route::name('qalam-branches.')->group($routes);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-branches.localized.')->group($routes);
