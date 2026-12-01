<?php

namespace App\Http\Controllers\Authentication;

use App\Authentication\Otp\Exceptions\OtpIssuanceThrottledException;
use App\Authentication\Otp\Services\OtpChallengeService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Authentication\RequestLoginOtpRequest;
use Illuminate\Http\JsonResponse;

final class LoginOtpController extends Controller
{
    public function __invoke(RequestLoginOtpRequest $request, OtpChallengeService $otpChallengeService): JsonResponse {
        try {
            $challenge = $otpChallengeService->issueLogin($request->validated('mobile'));
        } catch (OtpIssuanceThrottledException) {
            return response()->json([
                'message' => 'Too many OTP requests. Please try again later.',
            ], 429)->header(
                'Cache-Control',
                'private, no-store',
            );
        }

        return response()->json([
            'context_id' => $challenge->contextId,
            'expires_at' => $challenge->expiresAt->toIso8601String(),
            'resend_available_at' => $challenge->resendAvailableAt->toIso8601String(),
        ])->header(
            'Cache-Control',
            'private, no-store',
        );
    }
}
