<?php

use App\Authentication\Otp\Services\OtpCodeGenerator;

it('generates a six digit OTP by default policy', function () {
    $generator = new OtpCodeGenerator;

    $code = $generator->generate(6);

    expect($code)
        ->toBeString()
        ->toHaveLength(6)
        ->toMatch('/\A[0-9]{6}\z/');
});

it('generates OTP codes with supported lengths', function (
    int $length,
) {
    $generator = new OtpCodeGenerator;

    $code = $generator->generate($length);

    expect($code)
        ->toHaveLength($length)
        ->toMatch('/\A[0-9]+\z/');
})->with([
    6,
    7,
    8,
]);

it('rejects unsupported OTP lengths', function (
    int $length,
) {
    $generator = new OtpCodeGenerator;

    expect(
        fn () => $generator->generate($length),
    )->toThrow(InvalidArgumentException::class);
})->with([
    -1,
    0,
    1,
    4,
    5,
    9,
    100,
]);

it('consistently generates correctly formatted OTP codes', function () {
    $generator = new OtpCodeGenerator;

    for ($iteration = 0; $iteration < 100; $iteration++) {
        expect($generator->generate(6))
            ->toMatch('/\A[0-9]{6}\z/');
    }
});
