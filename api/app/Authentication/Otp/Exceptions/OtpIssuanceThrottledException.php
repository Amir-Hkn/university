<?php

namespace App\Authentication\Otp\Exceptions;

use RuntimeException;

final class OtpIssuanceThrottledException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('OTP issuance limit exceeded.');
    }
}
