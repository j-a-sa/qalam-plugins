<?php

use Illuminate\Support\Facades\Route;
use QalamQuotations\Http\QuotationController;

Route::prefix('qalam-quotations')->name('qalam-quotations.')->group(function () {
    Route::get('/{id}/print', [QuotationController::class, 'print'])->whereNumber('id')->name('print');
    Route::get('/{id}/pdf', [QuotationController::class, 'pdf'])->whereNumber('id')->name('pdf');
});

Route::withoutMiddleware('web')->get('/qalam-quotations/font/{weight}.ttf', [QuotationController::class, 'font'])
    ->whereIn('weight', ['regular', 'bold'])
    ->name('qalam-quotations.font');
