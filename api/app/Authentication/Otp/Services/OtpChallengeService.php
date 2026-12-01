<?php

namespace App\Authentication\Otp\Services;

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Data\IssuedOtpChallenge;
use App\Authentication\Otp\Data\OtpSmsMessage;
use App\Authentication\Otp\Exceptions\OtpIssuanceThrottledException;
use App\Authentication\Otp\Exceptions\OtpSmsDeliveryException;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Models\OtpChallenge;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;
use Throwable;

final class OtpChallengeService
{
    public function __construct(private readonly OtpSmsSender $smsSender, private readonly OtpCodeGenerator $codeGenerator, private readonly OtpSecretVerifier $secretVerifier, private readonly MobileNumberNormalizer $mobileNormalizer) {}

    public function issue(string $mobile, OtpPurpose $purpose, ?int $userId = null): IssuedOtpChallenge {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('OTP issuance must run outside an existing transaction.');
        }

        $destination = $this->mobileNormalizer->normalize($mobile);

        [$challenge, $message] = DB::transaction(
            function () use ($destination, $purpose, $userId): array {
                DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');

                $this->acquireIssuanceLock($destination);
                $issuedAt = now()->toImmutable()->startOfSecond();
                $this->validatePurpose($destination, $purpose, $userId);
                $this->ensureIssuanceAllowed($destination, $issuedAt);
                $this->invalidatePreviousChallenges($destination, $purpose, $issuedAt);

                $contextId = (string) Str::uuid();

                $code = $this->codeGenerator->generate(config('otp.length'));

                $challenge = new OtpChallenge;
                $challenge->forceFill([
                    'user_id' => $userId,
                    'destination' => $destination,
                    'purpose' => $purpose,
                    'context_id' => $contextId,
                    'secret_verifier' => $this->secretVerifier
                        ->make(
                            contextId: $contextId,
                            destination: $destination,
                            purpose: $purpose,
                            code: $code,
                        ),
                    'attempts' => 0,
                    'issued_at' => $issuedAt,
                    'expires_at' => $issuedAt->addSeconds(config('otp.expiration_seconds'))
                ]);
                $challenge->save();
                return [
                    $challenge,
                    new OtpSmsMessage(
                        destination: $destination,
                        purpose: $purpose,
                        code: $code
                    ),
                ];
            },
            3,
        );

        $this->deliver($challenge, $message);
        return new IssuedOtpChallenge(
            contextId: $challenge->context_id,
            expiresAt: $challenge->expires_at,
            resendAvailableAt: $challenge->issued_at->addSeconds(config('otp.resend_cooldown_seconds'))
        );
    }

    private function acquireIssuanceLock(string $destination): void {
        DB::selectOne(
            'SELECT pg_advisory_xact_lock(
                hashtextextended(CAST(? AS text), 0)
            )',
            ['university:otp:issue:'.$destination],
        );
    }

    private function validatePurpose(string $destination, OtpPurpose $purpose, ?int $userId): void {
        if ($purpose === OtpPurpose::Registration) {
            if ($userId !== null) {
                throw new InvalidArgumentException('Registration OTP must not reference a user.');
            }
            return;
        }

        if ($userId === null) {
            throw new InvalidArgumentException('Login OTP requires a user.');
        }

        $eligibleUserExists = User::query()
            ->whereKey($userId)
            ->where('mobile', $destination)
            ->where('status', UserStatus::Active->value)
            ->whereNotNull('mobile_verified_at')
            ->exists();

        if (! $eligibleUserExists) {
            throw new InvalidArgumentException('User is not eligible for login OTP.');
        }
    }

    private function ensureIssuanceAllowed(string $destination, CarbonImmutable $issuedAt): void {
        $cooldownStartsAt = $issuedAt->subSeconds(config('otp.resend_cooldown_seconds'));

        $isWithinCooldown = OtpChallenge::query()
            ->where('destination', $destination)
            ->where('issued_at', '>', $cooldownStartsAt)
            ->exists();

        if ($isWithinCooldown) {
            throw new OtpIssuanceThrottledException;
        }

        $issuedCount = OtpChallenge::query()
            ->where('destination', $destination)
            ->where(
                'issued_at',
                '>',
                $issuedAt->subHour(),
            )
            ->count();

        if ($issuedCount >= config('otp.rate_limits.send_per_destination_per_hour')) {
            throw new OtpIssuanceThrottledException;
        }
    }

    private function invalidatePreviousChallenges(string $destination, OtpPurpose $purpose, CarbonImmutable $invalidatedAt): void {
        OtpChallenge::query()
            ->where('destination', $destination)
            ->where('purpose', $purpose->value)
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->update([
                'invalidated_at' => $invalidatedAt,
                'secret_verifier' => null,
            ]);
    }

    private function deliver(OtpChallenge $challenge, #[SensitiveParameter] OtpSmsMessage $message): void {
        try {
            $this->smsSender->send($message);
        } catch (Throwable) {
            $invalidatedAt = now()
                ->toImmutable()
                ->startOfSecond();

            if ($invalidatedAt->lt($challenge->issued_at)) {
                $invalidatedAt = $challenge->issued_at;
            }

            OtpChallenge::query()
                ->whereKey($challenge->id)
                ->whereNull('consumed_at')
                ->whereNull('invalidated_at')
                ->update([
                    'invalidated_at' => $invalidatedAt,
                    'secret_verifier' => null,
                ]);
            throw new OtpSmsDeliveryException;
        }
    }
}
