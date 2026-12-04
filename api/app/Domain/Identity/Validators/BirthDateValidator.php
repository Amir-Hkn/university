<?php

namespace App\Domain\Identity\Validators;

use DateTimeInterface;

final class BirthDateValidator
{
    public function isValid(mixed $birthDate, DateTimeInterface $today): bool {
        if (! is_string($birthDate)) {
            return false;
        }

        if (
            preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $birthDate, $matches) !== 1) {
            return false;
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if (! checkdate($month, $day, $year)) {
            return false;
        }

        return strcmp($birthDate, $today->format('Y-m-d')) <= 0;
    }
}
