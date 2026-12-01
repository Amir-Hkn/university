<?php

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Data\OtpSmsMessage;
use App\Authentication\Otp\Exceptions\OtpSmsDeliveryException;
use App\Authentication\Otp\Providers\LocalOtpSmsSender;
use App\Enums\OtpPurpose;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->app->instance('env', 'local');

    config([
        'otp.sms.driver' => 'sandbox',

        'app.key' => 'base64:'.base64_encode(
                str_repeat('x', 32),
            ),

        'cache.stores.otp-sandbox' => [
            'driver' => 'array',
        ],
    ]);

    $this->sender = app(OtpSmsSender::class);

    $this->message = new OtpSmsMessage(
        destination: LocalOtpSmsSender::TEST_DESTINATION,
        purpose: OtpPurpose::Registration,
        code: '004218',
    );
});

it('resolves the sandbox provider in the local environment', function () {
    expect($this->sender)
        ->toBeInstanceOf(LocalOtpSmsSender::class);
});

it('stores OTP codes in encrypted form', function () {
    $this->sender->send($this->message);

    $encrypted = Cache::store('otp-sandbox')
        ->get('otp-sandbox:registration');

    expect($encrypted)
        ->toBeString()
        ->not->toBe('004218');

    expect($this->sender->take(OtpPurpose::Registration))
        ->toBe('004218');
});

it('removes the sandbox message after retrieval', function () {
    $this->sender->send($this->message);

    expect($this->sender->take(OtpPurpose::Registration))
        ->toBe('004218');

    expect($this->sender->take(OtpPurpose::Registration))
        ->toBeNull();
});

it('rejects non-sandbox mobile numbers', function () {
    $message = new OtpSmsMessage(
        destination: '+12025550124',
        purpose: OtpPurpose::Registration,
        code: '004218',
    );

    expect(
        fn () => $this->sender->send($message),
    )->toThrow(OtpSmsDeliveryException::class);
});

it('isolates registration and login messages', function () {
    $this->sender->send($this->message);

    $this->sender->send(new OtpSmsMessage(
        destination: LocalOtpSmsSender::TEST_DESTINATION,
        purpose: OtpPurpose::Login,
        code: '008765',
    ));

    expect($this->sender->take(OtpPurpose::Registration))
        ->toBe('004218');

    expect($this->sender->take(OtpPurpose::Login))
        ->toBe('008765');
});

it('expires sandbox messages', function () {
    $this->freezeSecond();

    $this->sender->send($this->message);

    $this->travel(120)->seconds();

    expect($this->sender->take(OtpPurpose::Registration))
        ->toBeNull();
});

it('rejects the sandbox driver outside local', function (
    string $environment,
) {
    $this->app->instance('env', $environment);

    $this->app->forgetScopedInstances();

    expect(
        fn () => app(OtpSmsSender::class),
    )->toThrow(LogicException::class);

    expect(
        fn () => $this->sender->send($this->message),
    )->toThrow(LogicException::class);

    expect(
        fn () => $this->sender->take(OtpPurpose::Registration),
    )->toThrow(LogicException::class);
})->with([
    'production',
    'staging',
    'testing',
]);

it('retrieves a sandbox OTP through the artisan command', function () {
    $this->sender->send($this->message);

    $this->artisan('otp:sandbox:read', [
        'purpose' => 'registration',
    ])->expectsOutput('004218')
        ->assertExitCode(0);
});

it('rejects the artisan command outside local', function () {
    $this->app->instance('env', 'production');

    $this->artisan('otp:sandbox:read', [
        'purpose' => 'registration',
    ])->expectsOutput('OTP sandbox is disabled.')
        ->assertExitCode(1);
});

it('rejects the artisan command when sandbox is disabled', function () {
    config(['otp.sms.driver' => 'fake']);

    $this->artisan('otp:sandbox:read', [
        'purpose' => 'registration',
    ])->expectsOutput('OTP sandbox is disabled.')
        ->assertExitCode(1);
});
