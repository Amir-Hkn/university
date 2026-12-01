<?php

namespace App\Http\Controllers\Authentication;

use App\Authentication\Exceptions\AuthenticationFailedException;
use App\Authentication\Services\PasswordAuthenticationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Authentication\LoginRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use App\Authentication\Services\OtpAuthenticationService;
use App\Http\Requests\Authentication\OtpLoginRequest;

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

    public function loginWithOtp(OtpLoginRequest $request, OtpAuthenticationService $authenticationService): Response {
        abort_if(
            Auth::guard('web')->check(),
            409,
            'Already authenticated.'
        );

        $user = $authenticationService->authenticate(
            contextId: $request->validated('context_id'),
            mobile: $request->validated('mobile'),
            code: $request->validated('code'),
        );

        abort_if(
            $user === null,
            401,
            'Authentication failed.',
        );

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->noContent()->header(
            'Cache-Control',
            'private, no-store',
        );
    }

    public function logout(Request $request,): Response {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
