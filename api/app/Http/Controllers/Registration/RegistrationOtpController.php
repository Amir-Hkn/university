<?php

namespace App\Http\Controllers\Registration;

use App\Authentication\Otp\Exceptions\OtpIssuanceThrottledException;
use App\Authentication\Otp\Exceptions\OtpSmsDeliveryException;
use App\Authentication\Otp\Services\OtpChallengeService;
use App\Enums\OtpPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\RequestRegistrationOtpRequest;
use Illuminate\Http\JsonResponse;

final class RegistrationOtpController extends Controller
{
    public function __invoke(RequestRegistrationOtpRequest $request, OtpChallengeService $otpChallengeService): JsonResponse {
        $validated = $request->validated();

        try {
            $challenge = $otpChallengeService->issue(mobile: $validated['mobile'], purpose: OtpPurpose::Registration);
        } catch (OtpIssuanceThrottledException) {
            return response()->json([
                'message' => 'Too many OTP requests. Please try again later.',
            ], 429)->header(
                'Cache-Control',
                'private, no-store',
            );
        } catch (OtpSmsDeliveryException) {
            return response()->json([
                'message' => 'Unable to send OTP. Please try again later.',
            ], 503)->header(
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
