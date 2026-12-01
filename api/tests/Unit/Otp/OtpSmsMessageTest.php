<?php

use App\Authentication\Otp\Data\OtpSmsMessage;
use App\Enums\OtpPurpose;

it('creates an OTP SMS message', function () {
    $message = new OtpSmsMessage(
        destination: '+989121234567',
        purpose: OtpPurpose::Registration,
        code: '004218',
    );

    expect($message->destination)
        ->toBe('+989121234567')
        ->and($message->purpose)
        ->toBe(OtpPurpose::Registration)
        ->and($message->code())
        ->toBe('004218');
});

it('supports login OTP messages', function () {
    $message = new OtpSmsMessage(
        destination: '+989121234567',
        purpose: OtpPurpose::Login,
        code: '123456',
    );

    expect($message->purpose)
        ->toBe(OtpPurpose::Login);
});

it('does not expose OTP codes during standard JSON serialization', function () {
    $message = new OtpSmsMessage(
        destination: '+989121234567',
        purpose: OtpPurpose::Registration,
        code: '004218',
    );

    $serialized = json_encode(
        $message,
        JSON_THROW_ON_ERROR,
    );

    expect($serialized)
        ->not->toContain('004218')
        ->not->toContain('"code"');
});

it('redacts sensitive values from debug information', function () {
    $message = new OtpSmsMessage(
        destination: '+12025550123',
        purpose: OtpPurpose::Registration,
        code: '004218',
    );

    $debugOutput = print_r($message, true);

    expect($debugOutput)
        ->not->toContain('004218')
        ->not->toContain('+12025550123')
        ->toContain('[REDACTED]');
});

it('prevents native PHP serialization of OTP messages', function () {
    $message = new OtpSmsMessage(
        destination: '+12025550123',
        purpose: OtpPurpose::Registration,
        code: '004218',
    );

    expect(
        fn () => serialize($message),
    )->toThrow(
        LogicException::class,
        'OTP SMS messages must not be serialized.',
    );
});
