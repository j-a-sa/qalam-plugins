<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use QalamComments\Http\CommentController;

Route::post('/qalam-comments/{post}', CommentController::class)
    ->whereNumber('post')
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('qalam-comments.store');

Route::get('/qalam-comments/{post}/sign-in', [CommentController::class, 'signIn'])
    ->whereNumber('post')
    ->name('qalam-comments.sign-in');
