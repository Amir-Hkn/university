<?php

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Providers\FakeOtpSmsSender;
use App\Authentication\Otp\Services\OtpSecretVerifier;
use App\Enums\OtpPurpose;

it('resolves the fake SMS sender in allowed environments', function (
    string $environment,
) {
    $this->app->instance('env', $environment);

    config([
        'otp.sms.driver' => 'fake',
    ]);

    expect(app(OtpSmsSender::class))
        ->toBeInstanceOf(FakeOtpSmsSender::class);
})->with([
    'local',
    'testing',
]);

it('uses the same SMS sender within the current scope', function () {
    config([
        'otp.sms.driver' => 'fake',
    ]);

    $firstSender = app(OtpSmsSender::class);

    $secondSender = app(OtpSmsSender::class);

    expect($firstSender)->toBe($secondSender);
});

it('resolves a new SMS sender after clearing scoped instances', function () {
    config([
        'otp.sms.driver' => 'fake',
    ]);

    $firstSender = app(OtpSmsSender::class);

    $this->app->forgetScopedInstances();

    $secondSender = app(OtpSmsSender::class);

    expect($secondSender)
        ->toBeInstanceOf(FakeOtpSmsSender::class)
        ->not->toBe($firstSender);
});

it('rejects the fake SMS sender in restricted environments', function (
    string $environment,
) {
    $this->app->instance('env', $environment);

    config([
        'otp.sms.driver' => 'fake',
    ]);

    expect(
        fn () => app(OtpSmsSender::class),
    )->toThrow(
        LogicException::class,
        'Fake OTP SMS sender is not allowed in this environment.',
    );
})->with([
    'production',
    'staging',
]);

it('rejects unsupported SMS drivers', function (
    ?string $driver,
) {
    config([
        'otp.sms.driver' => $driver,
    ]);

    expect(
        fn () => app(OtpSmsSender::class),
    )->toThrow(
        LogicException::class,
        'No supported OTP SMS driver is configured.',
    );
})->with([
    ['disabled'],
    ['unknown-provider'],
    [''],
    [null],
]);

it('resolves the OTP secret verifier using the configured key', function () {
    $key = str_repeat('ab', 32);

    config([
        'otp.hmac_key' => $key,
    ]);

    $verifier = app(OtpSecretVerifier::class);

    $expectedVerifier = new OtpSecretVerifier($key);

    $contextId = '123e4567-e89b-42d3-a456-426614174000';

    expect($verifier)
        ->toBeInstanceOf(OtpSecretVerifier::class);

    expect(
        $verifier->make(
            $contextId,
            '+989121234567',
            OtpPurpose::Registration,
            '004218',
        ),
    )->toBe(
        $expectedVerifier->make(
            $contextId,
            '+989121234567',
            OtpPurpose::Registration,
            '004218',
        ),
    );
});

it('rejects missing OTP HMAC key configuration', function () {
    config([
        'otp.hmac_key' => null,
    ]);

    expect(
        fn () => app(OtpSecretVerifier::class),
    )->toThrow(
        InvalidArgumentException::class,
        'Invalid OTP HMAC key configuration.',
    );
});

it('rejects malformed OTP HMAC key configuration', function () {
    config([
        'otp.hmac_key' => 'invalid-key',
    ]);

    expect(
        fn () => app(OtpSecretVerifier::class),
    )->toThrow(
        InvalidArgumentException::class,
        'Invalid OTP HMAC key configuration.',
    );
});
