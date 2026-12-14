<?php

use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamJobs\Http\JobController;

$routes = function () {
    Route::withoutMiddleware('web')->middleware('frontend')->get('/jobs', [JobController::class, 'index'])->name('index');
    Route::withoutMiddleware('web')->middleware('frontend')->get('/jobs/{slug}', [JobController::class, 'show'])->where('slug', '[^/]+')->name('show');
};

Route::name('qalam-jobs.')->group($routes);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-jobs.localized.')->group($routes);

Route::post('/qalam-jobs/apply/{slug}', [JobController::class, 'apply'])
    ->where('slug', '[^/]+')
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('qalam-jobs.apply');

Route::get('/qalam-jobs/cv/{application}', [JobController::class, 'cv'])->whereNumber('application')->name('qalam-jobs.cv');
