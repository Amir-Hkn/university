<?php

namespace App\Authentication\Otp\Contracts;

use App\Authentication\Otp\Data\OtpSmsMessage;
use App\Authentication\Otp\Exceptions\OtpSmsDeliveryException;
use SensitiveParameter;

interface OtpSmsSender
{
    /**
     * Submit an OTP message to the SMS provider.
     *
     * @throws OtpSmsDeliveryException
     */
    public function send(#[SensitiveParameter] OtpSmsMessage $message): void;
}
