<?php

namespace App\Authentication\Otp\Data;

use App\Enums\OtpPurpose;
use SensitiveParameter;

final readonly class OtpSmsMessage
{
    public function __construct(public string $destination, public OtpPurpose $purpose, #[SensitiveParameter] private string $code) {}

    public function code(): string
    {
        return $this->code;
    }
}
