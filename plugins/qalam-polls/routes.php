<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamPolls\Http\PollController;

Route::post('/qalam-polls/{poll}', [PollController::class, 'answer'])
    ->where('poll', '[^/]+')
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('qalam-polls.answer');

Route::get('/qalam-polls/{poll}/results', [PollController::class, 'results'])
    ->where('poll', '[^/]+')
    ->middleware('throttle:60,1')
    ->name('qalam-polls.results');
