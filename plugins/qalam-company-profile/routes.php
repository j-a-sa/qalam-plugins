<?php

use Illuminate\Support\Facades\Route;
use QalamCompanyProfile\Http\ProfileController;

Route::withoutMiddleware('web')->middleware('frontend')->get('/company-profile', [ProfileController::class, 'show'])->name('qalam-company-profile.show');
Route::withoutMiddleware('web')->get('/company-profile/capture.js', [ProfileController::class, 'capture'])->name('qalam-company-profile.capture');
