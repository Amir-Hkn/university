<?php

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Services\OtpChallengeService;
use App\Authentication\Otp\Services\OtpVerificationService;
use App\Enums\OtpPurpose;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseMigrations::class);

beforeEach(function () {
    config([
        'otp.hmac_key' => str_repeat('ab', 32),
        'otp.sms.driver' => 'fake',
    ]);

    $this->freezeSecond();

    $this->destination = '+12025550123';

    $this->sender = app(OtpSmsSender::class);

    $this->issuer = app(OtpChallengeService::class);

    $this->verification = app(
        OtpVerificationService::class,
    );

    $this->issued = $this->issuer->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    $this->code = $this->sender
        ->sentMessages()[0]
        ->code();

    $this->wrongCode = $this->code === '999999'
        ? '000000'
        : '999999';

    $this->challenge = OtpChallenge::query()
        ->where('context_id', $this->issued->contextId)
        ->sole();

    $this->consumeOtp = function (
        ?string $code = null,
        ?string $contextId = null,
        ?string $mobile = null,
        OtpPurpose $purpose = OtpPurpose::Registration,
        ?int $userId = null,
    ): bool {
        return DB::transaction(
            fn () => $this->verification->consume(
                contextId: $contextId ?? $this->issued->contextId,
                mobile: $mobile ?? $this->destination,
                purpose: $purpose,
                code: $code ?? $this->code,
                userId: $userId,
            ),
        );
    };
});

afterEach(function () {
    DB::table('otp_challenges')->delete();
});

it('consumes a valid registration OTP', function () {
    expect(($this->consumeOtp)())
        ->toBeTrue();

    $challenge = $this->challenge->fresh();

    expect($challenge->consumed_at)
        ->not->toBeNull()
        ->and($challenge->secret_verifier)
        ->toBeNull()
        ->and($challenge->invalidated_at)
        ->toBeNull()
        ->and($challenge->attempts)
        ->toBe(0);

    $this->assertDatabaseCount('users', 0);
});

it('rejects replay of a consumed OTP', function () {
    expect(($this->consumeOtp)())
        ->toBeTrue();

    $consumedAt = $this->challenge
        ->fresh()
        ->consumed_at
        ->timestamp;

    $this->travel(10)->seconds();

    expect(($this->consumeOtp)())
        ->toBeFalse();

    expect($this->challenge->fresh()->consumed_at->timestamp)
        ->toBe($consumedAt);
});

it('persists incorrect OTP attempts', function () {
    expect(
        ($this->consumeOtp)(code: $this->wrongCode),
    )->toBeFalse();

    $challenge = $this->challenge->fresh();

    expect($challenge->attempts)
        ->toBe(1)
        ->and($challenge->consumed_at)
        ->toBeNull()
        ->and($challenge->invalidated_at)
        ->toBeNull()
        ->and($challenge->secret_verifier)
        ->not->toBeNull();
});

it('allows a correct OTP after an incorrect attempt', function () {
    expect(
        ($this->consumeOtp)(code: $this->wrongCode),
    )->toBeFalse();

    expect(($this->consumeOtp)())
        ->toBeTrue();

    expect($this->challenge->fresh()->attempts)
        ->toBe(1);
});

it('invalidates an OTP after the maximum failed attempts', function () {
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        expect(
            ($this->consumeOtp)(code: $this->wrongCode),
        )->toBeFalse();
    }

    $challenge = $this->challenge->fresh();

    expect($challenge->attempts)
        ->toBe(5)
        ->and($challenge->invalidated_at)
        ->not->toBeNull()
        ->and($challenge->secret_verifier)
        ->toBeNull()
        ->and($challenge->consumed_at)
        ->toBeNull();

    expect(($this->consumeOtp)())
        ->toBeFalse();

    expect($this->challenge->fresh()->attempts)
        ->toBe(5);
});

it('uses the configured maximum attempt limit', function () {
    config(['otp.max_attempts' => 2]);

    expect(
        ($this->consumeOtp)(code: $this->wrongCode),
    )->toBeFalse();

    expect($this->challenge->fresh()->invalidated_at)
        ->toBeNull();

    expect(
        ($this->consumeOtp)(code: $this->wrongCode),
    )->toBeFalse();

    expect($this->challenge->fresh()->attempts)
        ->toBe(2)
        ->and($this->challenge->fresh()->invalidated_at)
        ->not->toBeNull();
});

it('rejects malformed OTP codes and records failed attempts', function (
    string $code,
) {
    expect(
        ($this->consumeOtp)(code: $code),
    )->toBeFalse();

    expect($this->challenge->fresh()->attempts)
        ->toBe(1);
})->with([
    '',
    'abcdef',
    '12345',
    '123456789',
    '12 345',
]);

it('accepts a valid OTP immediately before expiration', function () {
    $this->travel(119)->seconds();

    expect(($this->consumeOtp)())
        ->toBeTrue();
});

it('rejects and invalidates expired OTP challenges', function (
    int $elapsedSeconds,
) {
    $this->travel($elapsedSeconds)->seconds();

    expect(($this->consumeOtp)())
        ->toBeFalse();

    $challenge = $this->challenge->fresh();

    expect($challenge->consumed_at)
        ->toBeNull()
        ->and($challenge->invalidated_at)
        ->not->toBeNull()
        ->and($challenge->secret_verifier)
        ->toBeNull();
})->with([
    120,
    121,
    300,
]);

it('rejects OTP challenges before their issuance time', function () {
    $this->travel(-1)->seconds();

    expect(($this->consumeOtp)())
        ->toBeFalse();

    expect($this->challenge->fresh()->attempts)
        ->toBe(0);
});

it('rejects malformed context identifiers', function (
    string $contextId,
) {
    expect(
        ($this->consumeOtp)(contextId: $contextId),
    )->toBeFalse();

    expect($this->challenge->fresh()->attempts)
        ->toBe(0);
})->with([
    '',
    'invalid-context',
    '123456',
]);

it('rejects unknown context identifiers', function () {
    expect(
        ($this->consumeOtp)(
            contextId: (string) Str::uuid(),
        ),
    )->toBeFalse();

    expect($this->challenge->fresh()->attempts)
        ->toBe(0);
});

it('rejects a different mobile destination', function () {
    expect(
        ($this->consumeOtp)(
            mobile: '+12025550124',
        ),
    )->toBeFalse();

    expect($this->challenge->fresh()->attempts)
        ->toBe(0)
        ->and($this->challenge->fresh()->consumed_at)
        ->toBeNull();
});

it('rejects invalid mobile number formats', function () {
    expect(
        ($this->consumeOtp)(
            mobile: 'invalid-mobile',
        ),
    )->toBeFalse();

    expect($this->challenge->fresh()->attempts)
        ->toBe(0);
});

it('normalizes the mobile destination during verification', function () {
    expect(
        ($this->consumeOtp)(
            mobile: ' '.$this->destination.' ',
        ),
    )->toBeTrue();
});

it('rejects using a registration OTP for login', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
        'mobile_verified_at' => now(),
        'status' => 'active',
    ]);

    expect(
        ($this->consumeOtp)(
            purpose: OtpPurpose::Login,
            userId: $user->id,
        ),
    )->toBeFalse();

    expect($this->challenge->fresh()->consumed_at)
        ->toBeNull();
});

it('rejects registration consumption with a user ID', function () {
    $user = User::factory()->create();

    expect(
        ($this->consumeOtp)(
            userId: $user->id,
        ),
    )->toBeFalse();
});

it('rejects invalidated OTP challenges after resend', function () {
    $this->travel(60)->seconds();

    $secondChallenge = $this->issuer->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    expect(($this->consumeOtp)())
        ->toBeFalse();

    $secondCode = $this->sender
        ->sentMessages()[1]
        ->code();

    expect(
        ($this->consumeOtp)(
            code: $secondCode,
            contextId: $secondChallenge->contextId,
        ),
    )->toBeTrue();

    expect($this->challenge->fresh()->invalidated_at)
        ->not->toBeNull();
});

it('rejects OTP challenges with ambiguous contexts', function () {
    $duplicate = $this->challenge->replicate();

    $duplicate->save();

    expect(($this->consumeOtp)())
        ->toBeFalse();

    expect(
        OtpChallenge::query()
            ->whereNotNull('consumed_at')
            ->count(),
    )->toBe(0);
});

it('binds login OTP consumption to the intended user', function () {
    $user = User::factory()->create([
        'mobile' => '+12025550124',
        'mobile_verified_at' => now(),
        'status' => 'active',
    ]);

    $anotherUser = User::factory()->create([
        'mobile' => '+12025550125',
        'mobile_verified_at' => now(),
        'status' => 'active',
    ]);

    $loginChallenge = $this->issuer->issue(
        $user->mobile,
        OtpPurpose::Login,
        $user->id,
    );

    $loginCode = $this->sender
        ->sentMessages()[1]
        ->code();

    expect(
        ($this->consumeOtp)(
            code: $loginCode,
            contextId: $loginChallenge->contextId,
            mobile: $user->mobile,
            purpose: OtpPurpose::Login,
        ),
    )->toBeFalse();

    expect(
        ($this->consumeOtp)(
            code: $loginCode,
            contextId: $loginChallenge->contextId,
            mobile: $user->mobile,
            purpose: OtpPurpose::Login,
            userId: $anotherUser->id,
        ),
    )->toBeFalse();

    expect(
        ($this->consumeOtp)(
            code: $loginCode,
            contextId: $loginChallenge->contextId,
            mobile: $user->mobile,
            purpose: OtpPurpose::Login,
            userId: $user->id,
        ),
    )->toBeTrue();
});

it('rolls back OTP consumption when the outer workflow fails', function () {
    expect(
        fn () => DB::transaction(function () {
            $consumed = $this->verification->consume(
                contextId: $this->issued->contextId,
                mobile: $this->destination,
                purpose: OtpPurpose::Registration,
                code: $this->code,
            );

            expect($consumed)->toBeTrue();

            throw new RuntimeException(
                'Simulated registration failure.',
            );
        }),
    )->toThrow(
        RuntimeException::class,
        'Simulated registration failure.',
    );

    $challenge = $this->challenge->fresh();

    expect($challenge->consumed_at)
        ->toBeNull()
        ->and($challenge->secret_verifier)
        ->not->toBeNull();

    expect(($this->consumeOtp)())
        ->toBeTrue();
});

it('requires an active database transaction', function () {
    expect(
        fn () => $this->verification->consume(
            contextId: $this->issued->contextId,
            mobile: $this->destination,
            purpose: OtpPurpose::Registration,
            code: $this->code,
        ),
    )->toThrow(
        LogicException::class,
        'OTP consumption requires an active transaction.',
    );
});

it('rejects invalid attempt limit configuration', function (
    int $maxAttempts,
) {
    config(['otp.max_attempts' => $maxAttempts]);

    expect(
        fn () => ($this->consumeOtp)(),
    )->toThrow(
        LogicException::class,
        'Invalid OTP maximum attempts configuration.',
    );
})->with([
    0,
    -1,
    32768,
]);

it('does not report successful OTP consumption when persistence is cancelled', function () {
    OtpChallenge::updating(fn () => false);

    expect(
        fn () => ($this->consumeOtp)(),
    )->toThrow(
        LogicException::class,
        'Unable to persist the OTP challenge state.',
    );

    $challenge = $this->challenge->fresh();

    expect($challenge->consumed_at)
        ->toBeNull()
        ->and($challenge->secret_verifier)
        ->not->toBeNull();
});

it('does not silently ignore failed attempt persistence errors', function () {
    OtpChallenge::updating(fn () => false);

    expect(
        fn () => ($this->consumeOtp)(
            code: $this->wrongCode,
        ),
    )->toThrow(LogicException::class);

    expect($this->challenge->fresh()->attempts)
        ->toBe(0);
});

it('fails closed when expired challenge invalidation cannot be persisted', function () {
    $this->travel(120)->seconds();

    OtpChallenge::updating(fn () => false);

    expect(
        fn () => ($this->consumeOtp)(),
    )->toThrow(LogicException::class);

    expect($this->challenge->fresh()->consumed_at)
        ->toBeNull();
});
