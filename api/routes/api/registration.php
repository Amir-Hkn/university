<?php

use App\Http\Controllers\Registration\RegistrationOtpController;
use App\Http\Controllers\Registration\StudentRegistrationController;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\OtpRateLimit;

Route::prefix('auth/register')->name('auth.register.')->group(function () {
    Route::post(
        '/otp',
        RegistrationOtpController::class,
    )->middleware(OtpRateLimit::class.':send')->name('otp');

    Route::post(
        '/',
        StudentRegistrationController::class,
    )->middleware(OtpRateLimit::class.':verify')->name('store');
});
