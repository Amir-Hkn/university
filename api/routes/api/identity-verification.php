<?php

use App\Http\Controllers\Identity\StudentVerificationController;
use App\Http\Controllers\Identity\VerificationProgramController;
use App\Http\Middleware\RequireActiveAccount;
use Illuminate\Support\Facades\Route;

Route::prefix('student')->name('student.')
    ->middleware(['auth:sanctum', RequireActiveAccount::class, 'throttle:authenticated-api',])->group(function () {
    Route::get(
        '/identity-verification/programs',
        VerificationProgramController::class,
    )->name('identity-verification.programs');

    Route::prefix('identity-verifications')->name('identity-verifications.')->group(function () {
        Route::get(
            '/',
            [StudentVerificationController::class, 'index'],
        )->name('index');

        Route::post(
            '/',
            [StudentVerificationController::class, 'store'],
        )->name('store');

        Route::get(
            '/{caseId}',
            [StudentVerificationController::class, 'show'],
        )->whereNumber('caseId')->name('show');

        Route::patch(
            '/{caseId}',
            [StudentVerificationController::class, 'update'],
        )->whereNumber('caseId')->name('update');
    });
});
