<?php

namespace App\Http\Controllers\Authentication;

use App\Authentication\Exceptions\AuthenticationFailedException;
use App\Authentication\Services\PasswordAuthenticationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Authentication\LoginRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class SessionAuthenticationController extends Controller
{
    public function login(LoginRequest $request, PasswordAuthenticationService $authenticationService,): Response {
        abort_if(
            Auth::guard('web')->check(),
            409,
            'Already authenticated.',
        );

        try {
            $user = $authenticationService->authenticate($request->credentials(),);
        } catch (AuthenticationFailedException) {
            abort(401, 'Authentication failed.');
        }

        Auth::guard('web')->login($user);

        $request->session()->regenerate();

        return response()->noContent();
    }

    public function logout(Request $request,): Response {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
