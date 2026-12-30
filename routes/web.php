<?php

use App\Http\Controllers\InvoiceController;
use Illuminate\Support\Facades\Route;

Route::get('invoices/{id}/pdf', [InvoiceController::class, 'generateInvoice'])->name('invoices.pdf');

Route::middleware('auth')->group(function () {
    Route::post('sms-packages/{package}/checkout', [\App\Http\Controllers\SmsPackageController::class, 'checkout'])->name('sms-packages.checkout');
    Route::post('sms-packages/{purchase}/request-confirmation', [\App\Http\Controllers\SmsPackageController::class, 'requestConfirmation'])->name('sms-packages.request-confirmation');
    Route::post('sms-packages/{purchase}/cancel-attempt', [\App\Http\Controllers\SmsPackageController::class, 'cancelAttempt'])->name('sms-packages.cancel-attempt');
    Route::post('sms-packages/{purchase}/simulate', [\App\Http\Controllers\SmsPackageController::class, 'simulate'])->name('sms-packages.simulate');
    Route::get('sms-packages/{purchase}/return', [\App\Http\Controllers\SmsPackageController::class, 'returned'])->name('sms-packages.return');
    Route::get('sms-packages/{purchase}/cancel', [\App\Http\Controllers\SmsPackageController::class, 'cancelled'])->name('sms-packages.cancel');
});
