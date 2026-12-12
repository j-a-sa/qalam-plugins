<?php

use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use QalamMemberships\Http\MemberController;
use QalamMemberships\Plugin;

$routes = function () {
    Route::get('/', [MemberController::class, 'home'])->name('home');
    Route::get('/login', [MemberController::class, 'loginForm'])->name('login');
    Route::post('/login', [MemberController::class, 'login'])->middleware('throttle:20,1');
    Route::post('/logout', [MemberController::class, 'logout'])->name('logout');
    Route::get('/join', [MemberController::class, 'joinForm'])->name('join');
    Route::post('/join', [MemberController::class, 'join'])->middleware('throttle:10,1');
    Route::get('/verify/{member}/{hash}', [MemberController::class, 'verify'])->whereNumber('member')->where('hash', '[a-f0-9]{40}')->middleware('throttle:20,1')->name('verify');
    Route::get('/account', [MemberController::class, 'account'])->name('account');
    Route::post('/account', [MemberController::class, 'updateAccount']);
    Route::post('/account/plan', [MemberController::class, 'choosePlan'])->name('plan');
    Route::get('/forgot', [MemberController::class, 'forgotForm'])->name('forgot');
    Route::post('/forgot', [MemberController::class, 'forgot'])->middleware('throttle:10,1');
    Route::get('/reset/{token}', [MemberController::class, 'resetForm'])->name('reset');
    Route::post('/reset', [MemberController::class, 'reset'])->middleware('throttle:10,1');
};

Route::prefix(Plugin::base())->name('qalam-memberships.')->group($routes);
Route::prefix('{locale}/'.Plugin::base())->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-memberships.localized.')->group($routes);
