<?php

namespace App\Http\Controllers\Authentication;

use App\Authentication\Exceptions\AuthenticationFailedException;
use App\Authentication\Services\PasswordAuthenticationService;
use App\Authentication\Services\RefreshTokenService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Authentication\RefreshTokenRequest;
use App\Http\Requests\Authentication\TokenLoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use App\Authentication\Services\OtpAuthenticationService;
use App\Http\Requests\Authentication\TokenOtpLoginRequest;

class TokenAuthenticationController extends Controller
{
    public function login(TokenLoginRequest $request, PasswordAuthenticationService $authenticationService, RefreshTokenService $refreshTokenService,): JsonResponse {
        abort_if(
            $request->hasSession(),
            403,
            'A stateless request is required.',
        );

        try {
            $user = $authenticationService->authenticate(
                $request->credentials(),
            );
        } catch (AuthenticationFailedException) {
            abort(401, 'Authentication failed.');
        }

        $tokens = $refreshTokenService->start(
            $user,
            $request->validated('device_name'),
        );

        return response()->json($tokens)
            ->header('Cache-Control', 'no-store');
    }

    public function loginWithOtp(TokenOtpLoginRequest $request, OtpAuthenticationService $authenticationService): JsonResponse {
        abort_if(
            $request->hasSession(),
            403,
            'A stateless request is required.',
        );

        $tokens = $authenticationService
            ->authenticateForDevice(
                contextId: $request->validated('context_id'),
                mobile: $request->validated('mobile'),
                code: $request->validated('code'),
                deviceName: $request->validated('device_name'),
            );

        abort_if(
            $tokens === null,
            401,
            'Authentication failed.',
        );

        return response()->json($tokens)->header('Cache-Control', 'no-store');
    }

    public function refresh(RefreshTokenRequest $request, RefreshTokenService $refreshTokenService,): JsonResponse {
        abort_if(
            $request->hasSession(),
            403,
            'A stateless request is required.',
        );

        $tokens = $refreshTokenService->rotate(
            $request->validated('refresh_token'),
        );

        abort_if(
            $tokens === null,
            401,
            'Authentication failed.',
        );

        return response()->json($tokens)
            ->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request, RefreshTokenService $refreshTokenService,): Response {
        $refreshTokenService->revokeForAccessToken(
            $request->user()->currentAccessToken(),
        );

        return response()->noContent();
    }

    public function logoutWithRefreshToken(RefreshTokenRequest $request, RefreshTokenService $refreshTokenService,): Response {
        abort_if(
            $request->hasSession(),
            403,
            'A stateless request is required.',
        );

        $refreshTokenService->revokeForRefreshToken(
            $request->validated('refresh_token'),
        );

        return response()->noContent();
    }
}
