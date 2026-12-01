<?php

namespace App\Authentication\Otp\Services;

use InvalidArgumentException;

final class OtpCodeGenerator
{
    public function generate(int $length): string
    {
        if ($length < 6 || $length > 8) {
            throw new InvalidArgumentException('OTP length must be between 6 and 8 digits.');
        }

        $maximum = (10 ** $length) - 1;

        return str_pad(
            (string)random_int(0, $maximum),
            $length,
            '0',
            STR_PAD_LEFT
        );
    }
}
