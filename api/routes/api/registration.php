<?php

use App\Http\Controllers\Registration\RegistrationOtpController;
use App\Http\Controllers\Registration\StudentRegistrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth/register')->name('auth.register.')->group(function () {
    Route::post(
        '/otp',
        RegistrationOtpController::class,
    )->middleware('throttle:otp-send')->name('otp');

    Route::post(
        '/',
        StudentRegistrationController::class,
    )->middleware('throttle:otp-verify')->name('store');
});
