<?php

use App\Authentication\Otp\Services\OtpSecretVerifier;
use App\Enums\OtpPurpose;

beforeEach(function () {
    $this->key = str_repeat('ab', 32);

    $this->verifier = new OtpSecretVerifier(
        $this->key,
    );

    $this->contextId = '123e4567-e89b-42d3-a456-426614174000';

    $this->destination = '+989121234567';

    $this->purpose = OtpPurpose::Registration;

    $this->code = '004218';

    $this->storedVerifier = $this->verifier->make(
        $this->contextId,
        $this->destination,
        $this->purpose,
        $this->code,
    );
});

it('generates a valid SHA256 HMAC verifier', function () {
    expect($this->storedVerifier)
        ->toBeString()
        ->toHaveLength(64)
        ->toMatch('/\A[a-f0-9]{64}\z/')
        ->not->toBe($this->code);
});

it('generates identical verifiers for identical inputs', function () {
    $secondVerifier = $this->verifier->make(
        $this->contextId,
        $this->destination,
        $this->purpose,
        $this->code,
    );

    expect($secondVerifier)
        ->toBe($this->storedVerifier);
});

it('accepts the correct OTP code', function () {
    expect(
        $this->verifier->matches(
            $this->storedVerifier,
            $this->contextId,
            $this->destination,
            $this->purpose,
            $this->code,
        ),
    )->toBeTrue();
});

it('rejects an incorrect OTP code', function () {
    expect(
        $this->verifier->matches(
            $this->storedVerifier,
            $this->contextId,
            $this->destination,
            $this->purpose,
            '999999',
        ),
    )->toBeFalse();
});

it('rejects a different context identifier', function () {
    expect(
        $this->verifier->matches(
            $this->storedVerifier,
            '123e4567-e89b-42d3-a456-426614174001',
            $this->destination,
            $this->purpose,
            $this->code,
        ),
    )->toBeFalse();
});

it('rejects a different destination', function () {
    expect(
        $this->verifier->matches(
            $this->storedVerifier,
            $this->contextId,
            '+989351234567',
            $this->purpose,
            $this->code,
        ),
    )->toBeFalse();
});

it('rejects a different OTP purpose', function () {
    expect(
        $this->verifier->matches(
            $this->storedVerifier,
            $this->contextId,
            $this->destination,
            OtpPurpose::Login,
            $this->code,
        ),
    )->toBeFalse();
});

it('rejects verification using a different secret key', function () {
    $anotherVerifier = new OtpSecretVerifier(
        str_repeat('cd', 32),
    );

    expect(
        $anotherVerifier->matches(
            $this->storedVerifier,
            $this->contextId,
            $this->destination,
            $this->purpose,
            $this->code,
        ),
    )->toBeFalse();
});

it('rejects a removed secret verifier', function () {
    expect(
        $this->verifier->matches(
            null,
            $this->contextId,
            $this->destination,
            $this->purpose,
            $this->code,
        ),
    )->toBeFalse();
});

it('rejects malformed stored verifiers', function (
    string $storedVerifier,
) {
    expect(
        $this->verifier->matches(
            $storedVerifier,
            $this->contextId,
            $this->destination,
            $this->purpose,
            $this->code,
        ),
    )->toBeFalse();
})->with([
    '',
    'invalid-verifier',
    str_repeat('z', 64),
    str_repeat('a', 63),
    str_repeat('a', 65),
]);

it('rejects invalid OTP formats during generation', function (
    string $code,
) {
    expect(
        fn () => $this->verifier->make(
            $this->contextId,
            $this->destination,
            $this->purpose,
            $code,
        ),
    )->toThrow(InvalidArgumentException::class);
})->with([
    '',
    '12345',
    '123456789',
    'abcdef',
    '12 345',
    '-12345',
]);

it('rejects invalid OTP formats during verification', function (
    string $code,
) {
    expect(
        $this->verifier->matches(
            $this->storedVerifier,
            $this->contextId,
            $this->destination,
            $this->purpose,
            $code,
        ),
    )->toBeFalse();
})->with([
    '',
    '12345',
    '123456789',
    'abcdef',
    '12 345',
    '-12345',
]);

it('rejects invalid HMAC secret keys', function (
    ?string $key,
) {
    expect(
        fn () => new OtpSecretVerifier($key),
    )->toThrow(InvalidArgumentException::class);
})->with([
    [null],
    [''],
    ['weak-secret'],
    [str_repeat('a', 63)],
    [str_repeat('a', 65)],
    [str_repeat('z', 64)],
]);

it('preserves leading zeroes in OTP codes', function () {
    $verifier = $this->verifier->make(
        $this->contextId,
        $this->destination,
        $this->purpose,
        '000001',
    );

    expect(
        $this->verifier->matches(
            $verifier,
            $this->contextId,
            $this->destination,
            $this->purpose,
            '000001',
        ),
    )->toBeTrue();
});

it('supports all configured OTP length options', function (
    string $code,
) {
    $verifier = $this->verifier->make(
        $this->contextId,
        $this->destination,
        $this->purpose,
        $code,
    );

    expect(
        $this->verifier->matches(
            $verifier,
            $this->contextId,
            $this->destination,
            $this->purpose,
            $code,
        ),
    )->toBeTrue();
})->with([
    '123456',
    '1234567',
    '12345678',
]);
