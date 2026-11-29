<?php

namespace App\Http\Controllers\Authentication;

use App\Authentication\Exceptions\AuthenticationFailedException;
use App\Authentication\Services\AccessTokenService;
use App\Authentication\Services\PasswordAuthenticationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Authentication\TokenLoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TokenAuthenticationController extends Controller
{
    public function login(
        TokenLoginRequest $request,
        PasswordAuthenticationService $authenticationService,
        AccessTokenService $accessTokenService,
    ): JsonResponse {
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

        $token = $accessTokenService->issue(
            $user,
            $request->validated('device_name'),
        );

        return response()->json([
            'access_token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken
                ->expires_at
                ->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }

    public function logout(
        Request $request,
        AccessTokenService $accessTokenService,
    ): Response {
        $accessTokenService->revoke(
            $request->user()->currentAccessToken(),
        );

        return response()->noContent();
    }
}
