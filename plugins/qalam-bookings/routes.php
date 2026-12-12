<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamBookings\Config;
use QalamBookings\Http\BookingController;

$base = Config::base();

Route::withoutMiddleware('web')->middleware('frontend')->prefix($base)->group(function () {
    Route::get('/', [BookingController::class, 'index'])->name('qalam-bookings.index');
    Route::get('/slots/{slug}', [BookingController::class, 'slots'])->where('slug', '[^/]+')->name('qalam-bookings.slots');
    Route::get('/event/{slug}', [BookingController::class, 'event'])->where('slug', '[^/]+')->name('qalam-bookings.event');
    Route::get('/booking/{token}.ics', [BookingController::class, 'ics'])->where('token', '[A-Za-z0-9]{40}')->name('qalam-bookings.ics');
    Route::get('/booking/{token}', [BookingController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('qalam-bookings.show');
    Route::get('/{slug}', [BookingController::class, 'service'])->where('slug', '[^/]+')->name('qalam-bookings.service');
});

Route::withoutMiddleware(['web', ValidateCsrfToken::class])->prefix($base)->group(function () {
    Route::post('/booking/{token}/cancel', [BookingController::class, 'cancel'])->where('token', '[A-Za-z0-9]{40}')->name('qalam-bookings.cancel');
    Route::post('/event/{slug}', [BookingController::class, 'register'])->where('slug', '[^/]+')->name('qalam-bookings.register');
    Route::post('/{slug}', [BookingController::class, 'bookService'])->where('slug', '[^/]+')->name('qalam-bookings.book');
});
