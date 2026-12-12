<?php

use Illuminate\Support\Facades\Route;
use QalamInvoice\Http\InvoiceController;

Route::prefix('qalam-invoice')->name('qalam-invoice.')->group(function () {
    Route::get('/{id}/print', [InvoiceController::class, 'print'])->whereNumber('id')->name('print');
    Route::get('/{id}/pdf', [InvoiceController::class, 'pdf'])->whereNumber('id')->name('pdf');
    Route::get('/{id}/xml', [InvoiceController::class, 'xml'])->whereNumber('id')->name('xml');
});

Route::get('/invoice/{token}', [InvoiceController::class, 'shared'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('qalam-invoice.public');

Route::withoutMiddleware('web')->get('/qalam-invoice/font/{weight}.ttf', [InvoiceController::class, 'font'])
    ->whereIn('weight', ['regular', 'bold'])
    ->name('qalam-invoice.font');
