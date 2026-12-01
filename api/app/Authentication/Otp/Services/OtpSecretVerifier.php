<?php

namespace App\Authentication\Otp\Services;

use App\Enums\OtpPurpose;
use InvalidArgumentException;
use SensitiveParameter;

final readonly class OtpSecretVerifier
{
    private string $key;

    public function __construct(#[SensitiveParameter] ?string $hexKey) {
        if ($hexKey === null || preg_match('/\A[a-f0-9]{64}\z/', $hexKey) !== 1) {
            throw new InvalidArgumentException('Invalid OTP HMAC key configuration.');
        }
        $this->key = hex2bin($hexKey);
    }

    public function make(string $contextId, string $destination, OtpPurpose $purpose, #[SensitiveParameter] string $code): string {
        if (! $this->isValidCode($code)) {
            throw new InvalidArgumentException('Invalid OTP code format.');
        }

        $payload = json_encode(
            [
                'version' => 1,
                'context_id' => $contextId,
                'destination' => $destination,
                'purpose' => $purpose->value,
                'code' => $code
            ],
            JSON_THROW_ON_ERROR
        );

        return hash_hmac(
            'sha256',
            $payload,
            $this->key
        );
    }

    public function matches(#[SensitiveParameter] ?string $storedVerifier, string $contextId, string $destination, OtpPurpose $purpose, #[SensitiveParameter] string $code): bool {
        if ($storedVerifier === null || preg_match('/\A[a-f0-9]{64}\z/', $storedVerifier) !== 1 || ! $this->isValidCode($code)) {
            return false;
        }

        $candidateVerifier = $this->make(
            contextId: $contextId,
            destination: $destination,
            purpose: $purpose,
            code: $code
        );

        return hash_equals($storedVerifier, $candidateVerifier);
    }

    private function isValidCode(#[SensitiveParameter] string $code): bool {
        return preg_match('/\A[0-9]{6,8}\z/', $code) === 1;
    }
}
