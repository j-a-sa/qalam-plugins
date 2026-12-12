<?php

use Illuminate\Support\Facades\Route;
use QalamSections\Visual\PreviewController;

Route::get('/qalam-sections/visual/{post}/preview', PreviewController::class)->where('post', '[0-9]+')->name('qalam-sections.visual.preview');
Route::get('/qalam-sections/templates/{key}/preview', \QalamSections\Templates\PreviewController::class)->where('key', '[a-z-]{1,40}')->name('qalam-sections.templates.preview');
