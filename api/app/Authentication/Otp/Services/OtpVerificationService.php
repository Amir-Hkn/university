<?php

namespace App\Authentication\Otp\Services;

use App\Enums\OtpPurpose;
use App\Models\OtpChallenge;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;

final class OtpVerificationService
{
    public function __construct(private readonly OtpSecretVerifier $secretVerifier, private readonly MobileNumberNormalizer $mobileNormalizer) {}

    public function consume(string $contextId, string $mobile, OtpPurpose $purpose, #[SensitiveParameter] string $code, ?int $userId = null): bool {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('OTP consumption requires an active transaction.');
        }

        if (! Str::isUuid($contextId)) {
            return false;
        }

        try {
            $destination = $this->mobileNormalizer->normalize($mobile);
        } catch (InvalidArgumentException) {
            return false;
        }

        if (($purpose === OtpPurpose::Registration && $userId !== null) || ($purpose === OtpPurpose::Login && $userId === null)) {
            return false;
        }

        $maxAttempts = config('otp.max_attempts');

        if (! is_int($maxAttempts) || $maxAttempts < 1 || $maxAttempts > 32767) {
            throw new LogicException('Invalid OTP maximum attempts configuration.');
        }

        $challenge = $this->lockChallenge(strtolower($contextId), $purpose);

        if ($challenge === null) {
            return false;
        }

        if ($challenge->destination !== $destination || $challenge->user_id !== $userId) {
            return false;
        }

        if ($challenge->consumed_at !== null || $challenge->invalidated_at !== null) {
            return false;
        }

        $verifiedAt = now()->toImmutable()->startOfSecond();

        if ($verifiedAt->lt($challenge->issued_at)) {
            return false;
        }

        if ($challenge->expires_at->lte($verifiedAt) || $challenge->attempts >= $maxAttempts) {
            $this->invalidateChallenge(
                $challenge,
                $verifiedAt,
            );

            return false;
        }

        $matches = $this->secretVerifier->matches(
            storedVerifier: $challenge->secret_verifier,
            contextId: $challenge->context_id,
            destination: $challenge->destination,
            purpose: $challenge->purpose,
            code: $code,
        );

        if (! $matches) {
            $this->recordFailedAttempt(
                $challenge,
                $verifiedAt,
                $maxAttempts,
            );

            return false;
        }

        $this->persistChallenge($challenge, [
            'consumed_at' => $verifiedAt,
            'secret_verifier' => null,
        ]);

        return true;
    }

    private function lockChallenge(string $contextId, OtpPurpose $purpose): ?OtpChallenge {
        $challenges = OtpChallenge::query()
            ->where('context_id', $contextId)
            ->where('purpose', $purpose->value)
            ->orderBy('id')
            ->limit(2)
            ->lockForUpdate()
            ->get();

        if ($challenges->count() !== 1) {
            return null;
        }
        return $challenges->first();
    }

    private function recordFailedAttempt(OtpChallenge $challenge, CarbonImmutable $attemptedAt, int $maxAttempts): void {
        $attempts = $challenge->attempts + 1;

        $attributes = [
            'attempts' => $attempts,
        ];

        if ($attempts >= $maxAttempts) {
            $attributes['invalidated_at'] = $attemptedAt;

            $attributes['secret_verifier'] = null;
        }

        $this->persistChallenge(
            $challenge,
            $attributes,
        );
    }

    private function invalidateChallenge(OtpChallenge $challenge, CarbonImmutable $invalidatedAt): void {
        $this->persistChallenge($challenge, [
            'invalidated_at' => $invalidatedAt,
            'secret_verifier' => null,
        ]);
    }

    private function persistChallenge(OtpChallenge $challenge, array $attributes): void {
        if (! $challenge->forceFill($attributes)->save()) {
            throw new LogicException('Unable to persist the OTP challenge state.');
        }
    }
}
