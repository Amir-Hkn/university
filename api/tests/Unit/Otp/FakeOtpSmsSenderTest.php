<?php

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Data\OtpSmsMessage;
use App\Authentication\Otp\Exceptions\OtpSmsDeliveryException;
use App\Authentication\Otp\Providers\FakeOtpSmsSender;
use App\Enums\OtpPurpose;

beforeEach(function () {
    $this->sender = new FakeOtpSmsSender;

    $this->message = new OtpSmsMessage(
        destination: '+989121234567',
        purpose: OtpPurpose::Registration,
        code: '004218',
    );
});

it('implements the OTP SMS sender contract', function () {
    expect($this->sender)
        ->toBeInstanceOf(OtpSmsSender::class);
});

it('starts with no recorded messages', function () {
    expect($this->sender->sentMessages())
        ->toBeEmpty();
});

it('records a successfully submitted message', function () {
    $this->sender->send($this->message);

    expect($this->sender->sentMessages())
        ->toHaveCount(1)
        ->and($this->sender->sentMessages()[0])
        ->toBe($this->message);
});

it('records multiple submitted messages', function () {
    $secondMessage = new OtpSmsMessage(
        destination: '+989351234567',
        purpose: OtpPurpose::Login,
        code: '987654',
    );

    $this->sender->send($this->message);
    $this->sender->send($secondMessage);

    expect($this->sender->sentMessages())
        ->toHaveCount(2)
        ->toBe([
            $this->message,
            $secondMessage,
        ]);
});

it('simulates SMS delivery failure', function () {
    $this->sender->failNextSend();

    expect(
        fn () => $this->sender->send($this->message),
    )->toThrow(
        OtpSmsDeliveryException::class,
        'Unable to send OTP message.',
    );
});

it('does not record a failed message', function () {
    $this->sender->failNextSend();

    expect(
        fn () => $this->sender->send($this->message),
    )->toThrow(OtpSmsDeliveryException::class);

    expect($this->sender->sentMessages())
        ->toBeEmpty();
});

it('only fails the next send operation', function () {
    $this->sender->failNextSend();

    expect(
        fn () => $this->sender->send($this->message),
    )->toThrow(OtpSmsDeliveryException::class);

    $this->sender->send($this->message);

    expect($this->sender->sentMessages())
        ->toHaveCount(1);
});

it('keeps message history isolated between instances', function () {
    $anotherSender = new FakeOtpSmsSender;

    $this->sender->send($this->message);

    expect($this->sender->sentMessages())
        ->toHaveCount(1)
        ->and($anotherSender->sentMessages())
        ->toBeEmpty();
});
