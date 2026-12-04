<?php

namespace App\Domain\Identity\Validators;

final class NationalIdValidator
{
    public function isValid(mixed $nationalId): bool
    {
        if (! is_string($nationalId)) {
            return false;
        }

        if (preg_match('/\A[0-9]{10}\z/', $nationalId) !== 1) {
            return false;
        }

        if ($nationalId === str_repeat($nationalId[0], 10)) {
            return false;
        }

        $sum = 0;

        for ($index = 0; $index < 9; $index++) {
            $sum += (int) $nationalId[$index] * (10 - $index);
        }

        $remainder = $sum % 11;

        $expectedCheckDigit = $remainder < 2
            ? $remainder
            : 11 - $remainder;

        return (int) $nationalId[9] === $expectedCheckDigit;
    }
}
