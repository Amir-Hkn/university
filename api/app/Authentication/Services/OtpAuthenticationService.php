<?php

namespace App\Authentication\Services;

use App\Authentication\Otp\Services\MobileNumberNormalizer;
use App\Authentication\Otp\Services\OtpVerificationService;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;

final class OtpAuthenticationService
{
    public function __construct(
        private readonly OtpVerificationService $otpVerification,
        private readonly MobileNumberNormalizer $mobileNormalizer,
        private readonly RefreshTokenService $refreshTokenService,
    ) {}

    public function authenticate(string $contextId, string $mobile, #[SensitiveParameter] string $code): ?User {
        return $this->complete(
            $contextId,
            $mobile,
            $code,
            fn (User $user): User => $user
        );
    }

    public function authenticateForDevice(string $contextId, string $mobile, #[SensitiveParameter] string $code, string $deviceName): ?array {
        return $this->complete(
            $contextId,
            $mobile,
            $code,
            fn (User $user): array => $this->refreshTokenService->start($user, $deviceName)
        );
    }

    private function complete(string $contextId, string $mobile, #[SensitiveParameter] string $code, Closure $onAuthenticated): mixed {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('OTP authentication must run outside an existing transaction.');
        }

        try {
            $destination = $this->mobileNormalizer->normalize($mobile);
        } catch (InvalidArgumentException) {
            return null;
        }

        return DB::transaction(
            function () use ($contextId, $destination, $code, $onAuthenticated): mixed {
                DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');

                $userId = User::query()
                    ->where('mobile', $destination)
                    ->where('status', UserStatus::Active->value)
                    ->whereNotNull('mobile_verified_at')
                    ->value('id');

                if ($userId === null) {
                    return null;
                }

                $consumed = $this->otpVerification->consume(
                    contextId: $contextId,
                    mobile: $destination,
                    purpose: OtpPurpose::Login,
                    code: $code,
                    userId: $userId
                );

                if (! $consumed) {
                    return null;
                }

                $user = User::query()
                    ->whereKey($userId)
                    ->where('mobile', $destination)
                    ->where('status', UserStatus::Active->value)
                    ->whereNotNull('mobile_verified_at')
                    ->lockForUpdate()
                    ->first();

                if ($user === null) {
                    return null;
                }
                return $onAuthenticated($user);
            },
            3,
        );
    }
}
