<?php

use App\Authentication\Otp\Services\MobileNumberNormalizer;

it('accepts international mobile number formats', function (
    string $mobile,
) {
    $normalizer = new MobileNumberNormalizer;

    expect($normalizer->normalize($mobile))
        ->toBe($mobile);
})->with([
    '+989121234567',
    '+4915112345678',
    '+12025550123',
]);

it('removes surrounding whitespace', function () {
    $normalizer = new MobileNumberNormalizer;

    expect($normalizer->normalize('  +989121234567  '))
        ->toBe('+989121234567');
});

it('rejects invalid mobile number formats', function (
    string $mobile,
) {
    $normalizer = new MobileNumberNormalizer;

    expect(
        fn () => $normalizer->normalize($mobile),
    )->toThrow(InvalidArgumentException::class);
})->with([
    '',
    ' ',
    '09121234567',
    '00989121234567',
    '+0123456789',
    '+1234567890123456',
    '+98 9121234567',
    '+98-9121234567',
    '+98abcdefghi',
    'student@example.com',
    '+',
    '+1',
]);
