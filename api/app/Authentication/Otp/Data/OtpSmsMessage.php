<?php

namespace App\Authentication\Otp\Data;

use App\Enums\OtpPurpose;
use LogicException;
use SensitiveParameter;

final readonly class OtpSmsMessage
{
    public function __construct(public string $destination, public OtpPurpose $purpose, #[SensitiveParameter] private string $code) {}

    public function code(): string
    {
        return $this->code;
    }

    public function __debugInfo(): array
    {
        return [
            'destination' => '[REDACTED]',
            'purpose' => $this->purpose->value,
            'code' => '[REDACTED]',
        ];
    }

    public function __serialize(): array
    {
        throw new LogicException('OTP SMS messages must not be serialized.');
    }
}
