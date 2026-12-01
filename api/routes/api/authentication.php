<?php

use App\Http\Controllers\Authentication\SessionAuthenticationController;
use App\Http\Controllers\Authentication\TokenAuthenticationController;
use App\Http\Middleware\RequireActiveAccount;
use App\Http\Middleware\RequirePersonalAccessToken;
use App\Http\Middleware\RequireStatefulSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Authentication\AuthenticatedSessionController;
use App\Http\Controllers\Authentication\LoginOtpController;
use App\Http\Middleware\OtpRateLimit;

Route::prefix('auth')->group(function () {
    Route::post(
        '/login/otp',
        LoginOtpController::class,
    )->middleware(OtpRateLimit::class.':send')->name('auth.otp.issue');

    Route::middleware(RequireStatefulSession::class)->group(function () {
        Route::post(
            '/login',
            [SessionAuthenticationController::class, 'login'],
        )->middleware('throttle:password-login')->name('auth.session.login');

        Route::post(
            '/logout',
            [SessionAuthenticationController::class, 'logout'],
        )->middleware('auth:web')->name('auth.session.logout');

        Route::get(
            '/session',
            AuthenticatedSessionController::class,
        )->middleware([
            'auth:web',
            RequireActiveAccount::class,
            'throttle:authenticated-api',
        ])->name('auth.session.show');

        Route::post(
            '/login/otp/verify',
            [SessionAuthenticationController::class, 'loginWithOtp'],
        )->middleware(
            OtpRateLimit::class.':verify',
        )->name('auth.session.login.otp');
    });

    Route::prefix('token')->group(function () {
        Route::post(
            '/login',
            [TokenAuthenticationController::class, 'login'],
        )->middleware('throttle:password-login')->name('auth.token.login');

        Route::post(
            '/logout',
            [TokenAuthenticationController::class, 'logout'],
        )->middleware([
            'auth:sanctum',
            RequirePersonalAccessToken::class,
        ])->name('auth.token.logout');

        Route::post(
            '/refresh',
            [TokenAuthenticationController::class, 'refresh'],
        )->middleware('throttle:token-refresh')->name('auth.token.refresh');

        Route::post(
            '/revoke',
            [TokenAuthenticationController::class, 'logoutWithRefreshToken'],
        )->middleware('throttle:token-revoke')->name('auth.token.revoke');

        Route::post(
            '/login/otp',
            [TokenAuthenticationController::class, 'loginWithOtp'],
        )->middleware(
            OtpRateLimit::class.':verify',
        )->name('auth.token.login.otp');
    });
});

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware([
    'auth:sanctum',
    RequireActiveAccount::class,
    'throttle:authenticated-api',
]);
