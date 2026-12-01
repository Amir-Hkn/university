<?php

namespace App\Authentication\Otp\Data;

use Carbon\CarbonImmutable;

final readonly class IssuedOtpChallenge
{
    public function __construct(public string $contextId, public CarbonImmutable $expiresAt, public CarbonImmutable $resendAvailableAt) {}
}
