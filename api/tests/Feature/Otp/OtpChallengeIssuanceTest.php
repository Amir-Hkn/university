<?php

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Data\IssuedOtpChallenge;
use App\Authentication\Otp\Data\OtpSmsMessage;
use App\Authentication\Otp\Exceptions\OtpIssuanceThrottledException;
use App\Authentication\Otp\Exceptions\OtpSmsDeliveryException;
use App\Authentication\Otp\Providers\FakeOtpSmsSender;
use App\Authentication\Otp\Services\OtpChallengeService;
use App\Authentication\Otp\Services\OtpSecretVerifier;
use App\Enums\OtpPurpose;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

uses(DatabaseMigrations::class);

beforeEach(function () {
    config([
        'otp.hmac_key' => str_repeat('ab', 32),
        'otp.sms.driver' => 'fake',
    ]);

    $this->freezeSecond();

    $this->destination = '+12025550123';

    $this->sender = app(OtpSmsSender::class);

    $this->service = app(OtpChallengeService::class);
});

afterEach(function () {
    DB::table('otp_challenges')->delete();
});

it('issues a registration OTP challenge', function () {
    $result = $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    expect($result)
        ->toBeInstanceOf(IssuedOtpChallenge::class);

    expect(Str::isUuid($result->contextId))
        ->toBeTrue();

    $challenge = OtpChallenge::query()
        ->where('context_id', $result->contextId)
        ->sole();

    expect($challenge->destination)
        ->toBe($this->destination)
        ->and($challenge->purpose)
        ->toBe(OtpPurpose::Registration)
        ->and($challenge->user_id)
        ->toBeNull()
        ->and($challenge->attempts)
        ->toBe(0)
        ->and($challenge->consumed_at)
        ->toBeNull()
        ->and($challenge->invalidated_at)
        ->toBeNull();

    expect($challenge->secret_verifier)
        ->toMatch('/\A[a-f0-9]{64}\z/');

    expect($this->sender->sentMessages())
        ->toHaveCount(1);

    $message = $this->sender->sentMessages()[0];

    expect($message->destination)
        ->toBe($this->destination)
        ->and($message->purpose)
        ->toBe(OtpPurpose::Registration)
        ->and($message->code())
        ->toMatch('/\A[0-9]{6}\z/');

    $this->assertDatabaseCount('users', 0);
});

it('stores a verifier that matches the delivered OTP', function () {
    $result = $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    $challenge = OtpChallenge::query()
        ->where('context_id', $result->contextId)
        ->sole();

    $code = $this->sender->sentMessages()[0]->code();

    $verifier = app(OtpSecretVerifier::class);

    expect(
        $verifier->matches(
            $challenge->secret_verifier,
            $challenge->context_id,
            $challenge->destination,
            $challenge->purpose,
            $code,
        ),
    )->toBeTrue();

    expect($challenge->secret_verifier)
        ->not->toBe($code);
});

it('returns only safe challenge metadata', function () {
    $result = $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    expect(array_keys(get_object_vars($result)))
        ->toBe([
            'contextId',
            'expiresAt',
            'resendAvailableAt',
        ]);
});

it('uses the configured expiration and resend times', function () {
    $result = $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    expect($result->expiresAt->timestamp)
        ->toBe(now()->addSeconds(120)->timestamp)
        ->and($result->resendAvailableAt->timestamp)
        ->toBe(now()->addSeconds(60)->timestamp);
});

it('normalizes the mobile destination before issuance', function () {
    $this->service->issue(
        '  '.$this->destination.'  ',
        OtpPurpose::Registration,
    );

    $this->assertDatabaseHas('otp_challenges', [
        'destination' => $this->destination,
    ]);
});

it('rejects invalid mobile destinations', function () {
    expect(
        fn () => $this->service->issue(
            'invalid-mobile',
            OtpPurpose::Registration,
        ),
    )->toThrow(InvalidArgumentException::class);

    $this->assertDatabaseCount('otp_challenges', 0);

    expect($this->sender->sentMessages())
        ->toBeEmpty();
});

it('rejects registration challenges with a user ID', function () {
    $user = User::factory()->create();

    expect(
        fn () => $this->service->issue(
            $this->destination,
            OtpPurpose::Registration,
            $user->id,
        ),
    )->toThrow(InvalidArgumentException::class);

    $this->assertDatabaseCount('otp_challenges', 0);
});

it('rejects login challenges without a user ID', function () {
    expect(
        fn () => $this->service->issue(
            $this->destination,
            OtpPurpose::Login,
        ),
    )->toThrow(InvalidArgumentException::class);

    $this->assertDatabaseCount('otp_challenges', 0);
});

it('issues login challenges for eligible users', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
        'mobile_verified_at' => now(),
        'status' => 'active',
    ]);

    $result = $this->service->issue(
        $this->destination,
        OtpPurpose::Login,
        $user->id,
    );

    $this->assertDatabaseHas('otp_challenges', [
        'context_id' => $result->contextId,
        'user_id' => $user->id,
        'purpose' => 'login',
    ]);
});

it('rejects login challenges for ineligible users', function (
    string $status,
    bool $mobileVerified,
    string $requestedMobile,
) {
    $user = User::factory()->create([
        'mobile' => $this->destination,
        'mobile_verified_at' => $mobileVerified
            ? now()
            : null,
        'status' => $status,
    ]);

    expect(
        fn () => $this->service->issue(
            $requestedMobile,
            OtpPurpose::Login,
            $user->id,
        ),
    )->toThrow(InvalidArgumentException::class);

    $this->assertDatabaseCount('otp_challenges', 0);

    expect($this->sender->sentMessages())
        ->toBeEmpty();
})->with([
    ['suspended', true, '+12025550123'],
    ['active', false, '+12025550123'],
    ['active', true, '+12025550124'],
]);

it('rejects resend requests before the cooldown expires', function () {
    $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    $this->travel(59)->seconds();

    expect(
        fn () => $this->service->issue(
            ' '.$this->destination.' ',
            OtpPurpose::Registration,
        ),
    )->toThrow(
        OtpIssuanceThrottledException::class,
    );

    $this->assertDatabaseCount('otp_challenges', 1);

    expect($this->sender->sentMessages())
        ->toHaveCount(1);
});

it('allows resend at the cooldown boundary', function () {
    $first = $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    $this->travel(60)->seconds();

    $second = $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    expect($second->contextId)
        ->not->toBe($first->contextId);

    $this->assertDatabaseCount('otp_challenges', 2);

    $previous = OtpChallenge::query()
        ->where('context_id', $first->contextId)
        ->sole();

    expect($previous->invalidated_at)
        ->not->toBeNull()
        ->and($previous->secret_verifier)
        ->toBeNull();

    expect($this->sender->sentMessages())
        ->toHaveCount(2);
});

it('keeps cooldown limits isolated between destinations', function () {
    $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    $this->service->issue(
        '+12025550124',
        OtpPurpose::Registration,
    );

    $this->assertDatabaseCount('otp_challenges', 2);

    expect($this->sender->sentMessages())
        ->toHaveCount(2);
});

it('shares cooldown across OTP purposes', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
        'mobile_verified_at' => now(),
        'status' => 'active',
    ]);

    $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    expect(
        fn () => $this->service->issue(
            $this->destination,
            OtpPurpose::Login,
            $user->id,
        ),
    )->toThrow(
        OtpIssuanceThrottledException::class,
    );

    $this->assertDatabaseCount('otp_challenges', 1);
});

it('does not invalidate challenges belonging to another purpose', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
        'mobile_verified_at' => now(),
        'status' => 'active',
    ]);

    $registration = $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    $this->travel(60)->seconds();

    $this->service->issue(
        $this->destination,
        OtpPurpose::Login,
        $user->id,
    );

    $challenge = OtpChallenge::query()
        ->where('context_id', $registration->contextId)
        ->sole();

    expect($challenge->invalidated_at)
        ->toBeNull()
        ->and($challenge->secret_verifier)
        ->not->toBeNull();
});

it('enforces the rolling hourly destination limit', function () {
    $startedAt = now()->toImmutable();

    for ($index = 0; $index < 5; $index++) {
        $this->travelTo(
            $startedAt->addMinutes($index),
        );

        $this->service->issue(
            $this->destination,
            OtpPurpose::Registration,
        );
    }

    $this->travelTo($startedAt->addMinutes(5));

    expect(
        fn () => $this->service->issue(
            $this->destination,
            OtpPurpose::Registration,
        ),
    )->toThrow(
        OtpIssuanceThrottledException::class,
    );

    $this->assertDatabaseCount('otp_challenges', 5);

    $this->travelTo($startedAt->addHour());

    $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    $this->assertDatabaseCount('otp_challenges', 6);

    expect($this->sender->sentMessages())
        ->toHaveCount(6);
});

it('invalidates challenges when SMS delivery fails', function () {
    $this->sender->failNextSend();

    expect(
        fn () => $this->service->issue(
            $this->destination,
            OtpPurpose::Registration,
        ),
    )->toThrow(OtpSmsDeliveryException::class);

    $challenge = OtpChallenge::query()->sole();

    expect($challenge->invalidated_at)
        ->not->toBeNull()
        ->and($challenge->secret_verifier)
        ->toBeNull()
        ->and($challenge->consumed_at)
        ->toBeNull();

    expect($this->sender->sentMessages())
        ->toBeEmpty();
});

it('includes failed delivery attempts in issuance limits', function () {
    $this->sender->failNextSend();

    expect(
        fn () => $this->service->issue(
            $this->destination,
            OtpPurpose::Registration,
        ),
    )->toThrow(OtpSmsDeliveryException::class);

    expect(
        fn () => $this->service->issue(
            $this->destination,
            OtpPurpose::Registration,
        ),
    )->toThrow(
        OtpIssuanceThrottledException::class,
    );

    $this->assertDatabaseCount('otp_challenges', 1);
});

it('rolls back invalidation if challenge generation fails', function () {
    $first = $this->service->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    $this->travel(60)->seconds();

    config(['otp.length' => 0]);

    expect(
        fn () => $this->service->issue(
            $this->destination,
            OtpPurpose::Registration,
        ),
    )->toThrow(InvalidArgumentException::class);

    $previous = OtpChallenge::query()
        ->where('context_id', $first->contextId)
        ->sole();

    expect($previous->invalidated_at)
        ->toBeNull()
        ->and($previous->secret_verifier)
        ->not->toBeNull();

    $this->assertDatabaseCount('otp_challenges', 1);

    expect($this->sender->sentMessages())
        ->toHaveCount(1);
});

it('rejects issuance inside an existing transaction', function () {
    expect(
        fn () => DB::transaction(
            fn () => $this->service->issue(
                $this->destination,
                OtpPurpose::Registration,
            ),
        ),
    )->toThrow(LogicException::class);

    $this->assertDatabaseCount('otp_challenges', 0);

    expect($this->sender->sentMessages())
        ->toBeEmpty();
});

it('submits SMS only after the database transaction commits', function () {
    $sender = new class implements OtpSmsSender
    {
        public ?int $transactionLevel = null;

        public int $challengeCount = 0;

        public function send(
            #[SensitiveParameter]
            OtpSmsMessage $message,
        ): void {
            $this->transactionLevel = DB::transactionLevel();

            $this->challengeCount = OtpChallenge::query()
                ->count();
        }
    };

    $this->app->instance(
        OtpSmsSender::class,
        $sender,
    );

    app(OtpChallengeService::class)->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    expect($sender->transactionLevel)
        ->toBe(0)
        ->and($sender->challengeCount)
        ->toBe(1);
});

it('does not send an OTP when challenge persistence is cancelled', function () {
    OtpChallenge::creating(fn () => false);

    expect(
        fn () => $this->service->issue(
            $this->destination,
            OtpPurpose::Registration,
        ),
    )->toThrow(
        LogicException::class,
        'Unable to persist the OTP challenge.',
    );

    $this->assertDatabaseCount(
        'otp_challenges',
        0,
    );

    expect($this->sender->sentMessages())->toBeEmpty();
});

it('records a sanitized event when SMS delivery fails', function () {
    Log::spy();

    $this->sender->failNextSend();

    expect(
        fn () => $this->service->issue(
            $this->destination,
            OtpPurpose::Registration,
        ),
    )->toThrow(OtpSmsDeliveryException::class);

    Log::shouldHaveReceived('warning')
        ->once()
        ->with('otp.sms_delivery_failed', [
            'purpose' => 'registration',
        ]);
});
