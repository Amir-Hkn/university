<?php

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Providers\FakeOtpSmsSender;
use App\Enums\OtpPurpose;
use App\Models\OtpChallenge;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseMigrations::class);

beforeEach(function () {
    config([
        'otp.hmac_key' => str_repeat('ab', 32),
        'otp.sms.driver' => 'fake',
    ]);

    $this->seed(RoleSeeder::class);

    $this->freezeSecond();

    $this->destination = '+12025550123';

    $this->sender = new FakeOtpSmsSender;

    $this->app->instance(
        OtpSmsSender::class,
        $this->sender,
    );

    $this->requestOtp = function (
        ?string $mobile = null,
    ) {
        return $this->postJson(
            '/api/auth/register/otp',
            [
                'mobile' => $mobile ?? $this->destination,
            ],
        );
    };

    $this->registrationPayload = function (): array {
        $response = ($this->requestOtp)()
            ->assertOk();

        return [
            'mobile' => $this->destination,

            'context_id' => $response->json('context_id'),

            'code' => $this->sender
                ->sentMessages()[0]
                ->code(),
        ];
    };
});

afterEach(function () {
    DB::table('otp_challenges')->delete();

    DB::table('users')->delete();
});

it('issues a registration OTP through the public API', function () {
    $response = ($this->requestOtp)()
        ->assertOk()
        ->assertJsonStructure([
            'context_id',
            'expires_at',
            'resend_available_at',
        ]);

    expect(Str::isUuid($response->json('context_id')))
        ->toBeTrue();

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store');

    $this->assertDatabaseHas('otp_challenges', [
        'context_id' => $response->json('context_id'),
        'destination' => $this->destination,
        'purpose' => 'registration',
        'user_id' => null,
    ]);

    $this->assertDatabaseCount('users', 0);

    expect($this->sender->sentMessages())
        ->toHaveCount(1);

    expect($this->sender->sentMessages()[0]->purpose)
        ->toBe(OtpPurpose::Registration);
});

it('returns only safe OTP challenge metadata', function () {
    $response = ($this->requestOtp)()
        ->assertOk();

    expect(array_keys($response->json()))
        ->toBe([
            'context_id',
            'expires_at',
            'resend_available_at',
        ]);
});

it('returns the configured OTP expiration and cooldown timestamps', function () {
    ($this->requestOtp)()
        ->assertOk()
        ->assertJsonPath(
            'expires_at',
            now()->addSeconds(120)->toIso8601String(),
        )
        ->assertJsonPath(
            'resend_available_at',
            now()->addSeconds(60)->toIso8601String(),
        );
});

it('validates mobile numbers before issuing OTP challenges', function (
    mixed $mobile,
) {
    $this->postJson('/api/auth/register/otp', [
        'mobile' => $mobile,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('mobile');

    $this->assertDatabaseCount('otp_challenges', 0);

    expect($this->sender->sentMessages())
        ->toBeEmpty();
})->with([
    [''],
    [null],
    ['invalid-mobile'],
    ['09121234567'],
    ['+0123456789'],
    ['+1234567890123456'],
    [['invalid']],
]);

it('normalizes surrounding spaces in mobile numbers', function () {
    ($this->requestOtp)(
        ' '.$this->destination.' ',
    )->assertOk();

    $this->assertDatabaseHas('otp_challenges', [
        'destination' => $this->destination,
    ]);
});

it('rejects purpose and user injection during OTP issuance', function (
    string $field,
    mixed $value,
) {
    $this->postJson('/api/auth/register/otp', [
        'mobile' => $this->destination,
        $field => $value,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    $this->assertDatabaseCount('otp_challenges', 0);
})->with([
    ['purpose', 'login'],
    ['user_id', 1],
    ['role', 'site_admin'],
    ['role_id', 1],
    ['purpose', null],
]);

it('returns the same issuance response structure for existing and new mobiles', function () {
    User::factory()->create([
        'mobile' => '+12025550124',
    ]);

    $newMobileResponse = ($this->requestOtp)()
        ->assertOk();

    $existingMobileResponse = ($this->requestOtp)(
        '+12025550124',
    )->assertOk();

    expect(array_keys($newMobileResponse->json()))
        ->toBe(array_keys(
            $existingMobileResponse->json(),
        ));

    expect($newMobileResponse->json('expires_at'))
        ->toBe(
            $existingMobileResponse->json('expires_at'),
        );

    expect($this->sender->sentMessages())
        ->toHaveCount(2);

    $this->assertDatabaseCount('users', 1);
});

it('rejects OTP resend requests during the cooldown', function () {
    ($this->requestOtp)()->assertOk();

    ($this->requestOtp)()
        ->assertStatus(429)
        ->assertExactJson([
            'message' => 'Too many OTP requests. Please try again later.',
        ]);

    $this->assertDatabaseCount('otp_challenges', 1);

    expect($this->sender->sentMessages())
        ->toHaveCount(1);
});

it('allows OTP resend after the cooldown', function () {
    $first = ($this->requestOtp)()
        ->assertOk()
        ->json('context_id');

    $this->travel(60)->seconds();

    $second = ($this->requestOtp)()
        ->assertOk()
        ->json('context_id');

    expect($second)->not->toBe($first);

    $previous = OtpChallenge::query()
        ->where('context_id', $first)
        ->sole();

    expect($previous->invalidated_at)
        ->not->toBeNull()
        ->and($previous->secret_verifier)
        ->toBeNull();
});

it('returns service unavailable when SMS delivery fails', function () {
    $this->sender->failNextSend();

    ($this->requestOtp)()
        ->assertStatus(503)
        ->assertExactJson([
            'message' => 'Unable to send OTP. Please try again later.',
        ]);

    $challenge = OtpChallenge::query()->sole();

    expect($challenge->invalidated_at)
        ->not->toBeNull()
        ->and($challenge->secret_verifier)
        ->toBeNull();
});

it('registers a student using the public API', function () {
    $payload = ($this->registrationPayload)();

    $response = $this->postJson(
        '/api/auth/register',
        $payload,
    )->assertCreated()
        ->assertExactJson([
            'message' => 'Student account created.',
        ]);

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store');

    $user = User::query()->sole();

    expect($user->role->code)
        ->toBe('student')
        ->and($user->mobile)
        ->toBe($this->destination)
        ->and($user->mobile_verified_at)
        ->not->toBeNull();

    $this->assertDatabaseCount('users', 1);

    $this->assertDatabaseCount(
        'identity_verification_cases',
        0,
    );

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );

    $this->assertDatabaseCount(
        'refresh_token_families',
        0,
    );

    $this->assertGuest('web');
});

it('persists failed attempts after an incorrect OTP API request', function () {
    $payload = ($this->registrationPayload)();

    $payload['code'] = $payload['code'] === '999999'
        ? '000000'
        : '999999';

    $this->postJson('/api/auth/register', $payload)
        ->assertUnprocessable()
        ->assertExactJson([
            'message' => 'Unable to complete student registration.',
        ]);

    $challenge = OtpChallenge::query()->sole();

    expect($challenge->attempts)
        ->toBe(1)
        ->and($challenge->consumed_at)
        ->toBeNull();

    $this->assertDatabaseCount('users', 0);
});

it('rejects expired OTP registration requests', function () {
    $payload = ($this->registrationPayload)();

    $this->travel(120)->seconds();

    $this->postJson('/api/auth/register', $payload)
        ->assertUnprocessable()
        ->assertExactJson([
            'message' => 'Unable to complete student registration.',
        ]);

    $this->assertDatabaseCount('users', 0);
});

it('rejects registration OTP replay', function () {
    $payload = ($this->registrationPayload)();

    $this->postJson('/api/auth/register', $payload)
        ->assertCreated();

    $this->postJson('/api/auth/register', $payload)
        ->assertUnprocessable()
        ->assertExactJson([
            'message' => 'Unable to complete student registration.',
        ]);

    $this->assertDatabaseCount('users', 1);
});

it('does not disclose existing account details during duplicate registration', function () {
    $existingUser = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $originalAttributes = $existingUser
        ->fresh()
        ->getRawOriginal();

    $payload = ($this->registrationPayload)();

    $this->postJson('/api/auth/register', $payload)
        ->assertUnprocessable()
        ->assertExactJson([
            'message' => 'Unable to complete student registration.',
        ]);

    expect($existingUser->fresh()->getRawOriginal())
        ->toBe($originalAttributes);

    $this->assertDatabaseCount('users', 1);

    $this->assertGuest('web');
});

it('validates the required registration fields', function () {
    $this->postJson('/api/auth/register', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'mobile',
            'context_id',
            'code',
        ]);

    $this->assertDatabaseCount('users', 0);
});

it('rejects malformed registration inputs', function (
    string $field,
    mixed $value,
) {
    $payload = [
        'mobile' => $this->destination,
        'context_id' => (string) Str::uuid(),
        'code' => '004218',
    ];

    $payload[$field] = $value;

    $this->postJson('/api/auth/register', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    $this->assertDatabaseCount('users', 0);
})->with([
    ['mobile', 'invalid-mobile'],
    ['context_id', 'invalid-uuid'],
    ['code', 4218],
    ['code', 123456],
    ['code', 'abcdef'],
    ['code', '12345'],
    ['code', '1234567'],
    ['code', ['123456']],
]);

it('rejects server-controlled field injection', function (
    string $field,
    mixed $value,
) {
    $payload = ($this->registrationPayload)();

    $payload[$field] = $value;

    $this->postJson('/api/auth/register', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    $challenge = OtpChallenge::query()->sole();

    expect($challenge->consumed_at)
        ->toBeNull()
        ->and($challenge->attempts)
        ->toBe(0);

    $this->assertDatabaseCount('users', 0);
})->with([
    ['role', 'site_admin'],
    ['role_id', 5],
    ['role_id', null],
    ['status', 'active'],
    ['user_id', 1],
    ['purpose', 'login'],
    ['permissions', ['*']],
    ['mobile_verified_at', '2026-01-01'],
    ['email_verified_at', '2026-01-01'],
    ['identity_verified_at', '2026-01-01'],
    ['identity_verification_status', 'approved'],
]);

it('does not mass assign unexpected profile fields', function () {
    $payload = ($this->registrationPayload)();

    $payload['name'] = 'Injected Name';

    $payload['email'] = 'injected@example.com';

    $payload['password'] = 'unexpected-password';

    $this->postJson('/api/auth/register', $payload)
        ->assertCreated();

    $user = User::query()->sole();

    expect($user->name)
        ->toBeNull()
        ->and($user->email)
        ->toBeNull()
        ->and($user->password)
        ->toBeNull()
        ->and($user->role->code)
        ->toBe('student');
});
