<?php


namespace App\Authentication\Otp\Exceptions;

use RuntimeException;

final class OtpSmsDeliveryException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Unable to send OTP message.');
    }
}
