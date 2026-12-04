<?php

use App\Domain\Identity\Validators\BirthDateValidator;

it('accepts valid birth dates', function (string $birthDate) {
    $validator = new BirthDateValidator;

    $today = new DateTimeImmutable(
        '2026-12-02',
        new DateTimeZone('Asia/Tehran'),
    );

    expect(
        $validator->isValid($birthDate, $today)
    )->toBeTrue();
})->with([
    'regular date' => ['2000-05-15'],
    'leap year date' => ['2000-02-29'],
    'another leap year date' => ['2024-02-29'],
    'reference date' => ['2026-12-02'],
]);

it('rejects invalid birth dates', function (mixed $birthDate) {
    $validator = new BirthDateValidator;

    $today = new DateTimeImmutable(
        '2026-12-02',
        new DateTimeZone('Asia/Tehran'),
    );

    expect(
        $validator->isValid($birthDate, $today)
    )->toBeFalse();
})->with([
    'future date' => ['2026-12-03'],
    'future year' => ['2030-01-01'],
    'invalid leap year' => ['2023-02-29'],
    'invalid century leap year' => ['1900-02-29'],
    'invalid day' => ['2000-02-30'],
    'invalid month' => ['2000-13-01'],
    'zero month' => ['2000-00-01'],
    'zero day' => ['2000-01-00'],
    'zero year' => ['0000-01-01'],
    'invalid format' => ['01/01/2000'],
    'missing leading zero' => ['2000-1-01'],
    'datetime instead of date' => ['2000-01-01 10:00:00'],
    'trailing newline' => ["2000-01-01\n"],
    'empty string' => [''],
    'integer' => [20000101],
    'null' => [null],
    'array' => [['2000-01-01']],
]);
