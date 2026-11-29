<?php

use App\Http\Controllers\Authentication\SessionAuthenticationController;
use App\Http\Middleware\RequireStatefulSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->middleware(RequireStatefulSession::class)->group(function () {
        Route::post(
            '/login',
            [SessionAuthenticationController::class, 'login'],
        )->middleware('throttle:session-login')->name('auth.session.login');

        Route::post(
            '/logout',
            [SessionAuthenticationController::class, 'logout'],
        )->middleware('auth:web')->name('auth.session.logout');
    });

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
