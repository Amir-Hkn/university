<?php

namespace App\Authentication\Otp\Services;

use InvalidArgumentException;

final class MobileNumberNormalizer
{
    public function normalize(string $mobile): string
    {
        $mobile = trim($mobile, " \t\r\n");

        if (preg_match('/\A\+[1-9][0-9]{1,14}\z/', $mobile) !== 1) {
            throw new InvalidArgumentException('Invalid mobile number format.',);
        }
        return $mobile;
    }
}
