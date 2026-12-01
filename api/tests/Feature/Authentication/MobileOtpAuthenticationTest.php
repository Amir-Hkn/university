<?php

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Providers\FakeOtpSmsSender;
use App\Authentication\Services\OtpAuthenticationService;
use App\Enums\UserStatus;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

uses(DatabaseMigrations::class);

beforeEach(function () {
    config([
        'otp.hmac_key' => str_repeat('ab', 32),
        'otp.sms.driver' => 'fake',
        'sanctum.stateful' => ['localhost:3000'],
        'sanctum.expiration' => 15,
        'mobile_auth.refresh_lifetime_days' => 30,
    ]);

    $this->freezeSecond();

    $this->destination = '+12025550123';

    $this->sender = new FakeOtpSmsSender;

    $this->app->instance(
        OtpSmsSender::class,
        $this->sender,
    );

    $this->requestOtp = function (string $mobile) {
        return $this->postJson('/api/auth/login/otp', [
            'mobile' => $mobile,
        ]);
    };

    $this->loginPayload = function (User $user): array {
        $response = ($this->requestOtp)(
            $user->mobile,
        )->assertOk();

        return [
            'mobile' => $user->mobile,

            'context_id' => $response->json('context_id'),

            'code' => collect(
                $this->sender->sentMessages(),
            )->last()->code(),
        ];
    };
});

afterEach(function () {
    DB::table('refresh_tokens')->delete();

    DB::table('refresh_token_families')->delete();

    DB::table('personal_access_tokens')->delete();

    DB::table('otp_challenges')->delete();

    DB::table('sessions')->delete();

    DB::table('users')->delete();
});

it('issues a login OTP for an eligible account', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $response = ($this->requestOtp)(
        $user->mobile,
    )->assertOk();

    expect(array_keys($response->json()))
        ->toBe([
            'context_id',
            'expires_at',
            'resend_available_at',
        ]);

    expect(Str::isUuid($response->json('context_id')))
        ->toBeTrue();

    expect(
        $response->headers->hasCacheControlDirective(
            'no-store',
        ),
    )->toBeTrue();

    $this->assertDatabaseHas('otp_challenges', [
        'context_id' => $response->json('context_id'),
        'user_id' => $user->id,
        'purpose' => 'login',
        'invalidated_at' => null,
    ]);

    expect($this->sender->sentMessages())
        ->toHaveCount(1);

    $this->assertGuest('web');
});

it('creates an unusable decoy for ineligible accounts', function (
    string $accountState,
) {
    if ($accountState !== 'missing') {
        User::factory()->create([
            'mobile' => $this->destination,

            'status' => $accountState === 'suspended'
                ? UserStatus::Suspended
                : UserStatus::Active,

            'mobile_verified_at' => $accountState === 'unverified'
                ? null
                : now(),
        ]);
    }

    $response = ($this->requestOtp)(
        $this->destination,
    )->assertOk();

    expect(array_keys($response->json()))
        ->toBe([
            'context_id',
            'expires_at',
            'resend_available_at',
        ]);

    expect(Str::isUuid($response->json('context_id')))
        ->toBeTrue();

    $challenge = OtpChallenge::query()->sole();

    expect($challenge->user_id)
        ->toBeNull()
        ->and($challenge->invalidated_at)
        ->not->toBeNull()
        ->and($challenge->secret_verifier)
        ->toBeNull()
        ->and($challenge->consumed_at)
        ->toBeNull();

    expect($this->sender->sentMessages())
        ->toBeEmpty();

    $this->postJson('/api/auth/token/login/otp', [
        'mobile' => $this->destination,
        'context_id' => $response->json('context_id'),
        'code' => '004218',
        'device_name' => 'Android Phone',
    ])->assertUnauthorized()
        ->assertJsonPath(
            'message',
            'Authentication failed.',
        );

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
})->with([
    'missing',
    'suspended',
    'unverified',
]);

it('applies the same destination cooldown to real and decoy challenges', function (
    bool $accountExists,
) {
    if ($accountExists) {
        User::factory()->create([
            'mobile' => $this->destination,
        ]);
    }

    ($this->requestOtp)(
        $this->destination,
    )->assertOk();

    ($this->requestOtp)(
        $this->destination,
    )->assertStatus(429);

    $this->postJson('/api/auth/register/otp', [
        'mobile' => $this->destination,
    ])->assertStatus(429);

    $this->assertDatabaseCount('otp_challenges', 1);
})->with([
    true,
    false,
]);

it('includes decoys in the rolling destination limit', function () {
    $startedAt = now()->toImmutable();

    for ($index = 0; $index < 5; $index++) {
        $this->travelTo(
            $startedAt->addMinutes($index),
        );

        ($this->requestOtp)(
            $this->destination,
        )->assertOk();
    }

    $this->travelTo($startedAt->addMinutes(5));

    ($this->requestOtp)(
        $this->destination,
    )->assertStatus(429);

    $this->assertDatabaseCount('otp_challenges', 5);

    expect($this->sender->sentMessages())
        ->toBeEmpty();
});

it('keeps the login issuance response generic when SMS delivery fails', function () {
    User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $this->sender->failNextSend();

    ($this->requestOtp)(
        $this->destination,
    )->assertOk()
        ->assertJsonStructure([
            'context_id',
            'expires_at',
            'resend_available_at',
        ]);

    $challenge = OtpChallenge::query()->sole();

    expect($challenge->invalidated_at)
        ->not->toBeNull()
        ->and($challenge->secret_verifier)
        ->toBeNull();

    expect($this->sender->sentMessages())
        ->toBeEmpty();
});

it('does not make a decoy usable when an account is created later', function () {
    $response = ($this->requestOtp)(
        $this->destination,
    )->assertOk();

    User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $this->postJson('/api/auth/token/login/otp', [
        'mobile' => $this->destination,
        'context_id' => $response->json('context_id'),
        'code' => '004218',
        'device_name' => 'Android Phone',
    ])->assertUnauthorized();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
});

it('authenticates a mobile-only student through a stateful session', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
        'name' => null,
        'email' => null,
        'email_verified_at' => null,
        'password' => null,
    ]);

    $payload = ($this->loginPayload)($user);

    $this->withHeader(
        'Origin',
        'http://localhost:3000',
    );

    $this->withSession([
        'session-marker' => 'before-login',
    ]);

    $oldSessionId = session()->getId();

    $this->withCookie(
        config('session.cookie'),
        $oldSessionId,
    )->postJson(
        '/api/auth/login/otp/verify',
        $payload,
    )->assertNoContent()
        ->assertCookie(config('session.cookie'));

    expect(session()->getId())
        ->not->toBe($oldSessionId);

    $this->assertAuthenticatedAs($user, 'web');

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );

    $this->assertDatabaseCount(
        'identity_verification_cases',
        0,
    );

    $this->getJson('/api/auth/session')
        ->assertOk()
        ->assertJsonPath('role', 'student')
        ->assertJsonPath('name', null);

    $challenge = OtpChallenge::query()->sole();

    expect($challenge->consumed_at)
        ->not->toBeNull()
        ->and($challenge->secret_verifier)
        ->toBeNull();
});

it('issues access and refresh tokens through stateless OTP login', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $response = $this->postJson(
        '/api/auth/token/login/otp',
        [
            ...$payload,
            'device_name' => 'Android Phone',
        ],
    )->assertOk()
        ->assertJsonStructure([
            'access_token',
            'refresh_token',
            'token_type',
            'expires_at',
            'refresh_expires_at',
        ])
        ->assertJsonPath('token_type', 'Bearer')
        ->assertCookieMissing(config('session.cookie'));

    expect(
        $response->headers->hasCacheControlDirective(
            'no-store',
        ),
    )->toBeTrue();

    $this->assertGuest('web');

    $this->assertDatabaseCount(
        'personal_access_tokens',
        1,
    );

    $this->assertDatabaseCount(
        'refresh_token_families',
        1,
    );

    $this->assertDatabaseHas('refresh_tokens', [
        'token_hash' => hash(
            'sha256',
            $response->json('refresh_token'),
        ),
    ]);

    $this->withToken(
        $response->json('access_token'),
    )->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $user->id);
});

it('supports refresh token rotation after OTP login', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $first = $this->postJson(
        '/api/auth/token/login/otp',
        [
            ...$payload,
            'device_name' => 'Android Phone',
        ],
    )->assertOk();

    $second = $this->postJson(
        '/api/auth/token/refresh',
        [
            'refresh_token' => $first->json('refresh_token'),
        ],
    )->assertOk();

    expect($second->json('refresh_token'))
        ->not->toBe($first->json('refresh_token'));

    $this->assertDatabaseCount(
        'refresh_token_families',
        1,
    );

    $this->assertDatabaseCount(
        'refresh_tokens',
        2,
    );

    $this->assertDatabaseCount(
        'personal_access_tokens',
        1,
    );
});

it('rejects OTP replay across both login channels', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $this->postJson('/api/auth/token/login/otp', [
        ...$payload,
        'device_name' => 'Android Phone',
    ])->assertOk();

    $this->withHeader(
        'Origin',
        'http://localhost:3000',
    )->postJson(
        '/api/auth/login/otp/verify',
        $payload,
    )->assertUnauthorized();

    $this->assertGuest('web');

    $this->assertDatabaseCount(
        'personal_access_tokens',
        1,
    );
});

it('persists failed attempts after an incorrect login OTP', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $payload['code'] = $payload['code'] === '999999'
        ? '000000'
        : '999999';

    $this->postJson('/api/auth/token/login/otp', [
        ...$payload,
        'device_name' => 'Android Phone',
    ])->assertUnauthorized();

    expect(OtpChallenge::query()->sole()->attempts)
        ->toBe(1);

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
});

it('rejects login after the maximum OTP attempts', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $wrongCode = $payload['code'] === '999999'
        ? '000000'
        : '999999';

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/auth/token/login/otp', [
            ...$payload,
            'code' => $wrongCode,
            'device_name' => 'Android Phone',
        ])->assertUnauthorized();
    }

    $this->postJson('/api/auth/token/login/otp', [
        ...$payload,
        'device_name' => 'Android Phone',
    ])->assertUnauthorized();

    $challenge = OtpChallenge::query()->sole();

    expect($challenge->attempts)
        ->toBe(5)
        ->and($challenge->invalidated_at)
        ->not->toBeNull()
        ->and($challenge->secret_verifier)
        ->toBeNull();
});

it('rejects expired login OTPs', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $this->travel(120)->seconds();

    $this->postJson('/api/auth/token/login/otp', [
        ...$payload,
        'device_name' => 'Android Phone',
    ])->assertUnauthorized();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
});

it('rejects accounts that become ineligible after OTP issuance', function (
    string $change,
) {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $user->forceFill(match ($change) {
        'suspended' => [
            'status' => UserStatus::Suspended,
        ],

        'unverified' => [
            'mobile_verified_at' => null,
        ],

        'mobile-changed' => [
            'mobile' => '+12025550124',
            'mobile_verified_at' => null,
        ],
    })->save();

    $this->postJson('/api/auth/token/login/otp', [
        ...$payload,
        'device_name' => 'Android Phone',
    ])->assertUnauthorized();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
})->with([
    'suspended',
    'unverified',
    'mobile-changed',
]);

it('does not accept a registration OTP for login', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $response = $this->postJson(
        '/api/auth/register/otp',
        ['mobile' => $user->mobile],
    )->assertOk();

    $this->postJson('/api/auth/token/login/otp', [
        'mobile' => $user->mobile,

        'context_id' => $response->json('context_id'),

        'code' => $this->sender->sentMessages()[0]->code(),

        'device_name' => 'Android Phone',
    ])->assertUnauthorized();

    expect(OtpChallenge::query()->sole()->consumed_at)
        ->toBeNull();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
});

it('rejects stateless requests to the web OTP login endpoint', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $this->postJson(
        '/api/auth/login/otp/verify',
        $payload,
    )->assertForbidden();

    expect(OtpChallenge::query()->sole()->consumed_at)
        ->toBeNull();
});

it('rejects stateful requests to the token OTP login endpoint', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $this->withHeader(
        'Origin',
        'http://localhost:3000',
    )->postJson('/api/auth/token/login/otp', [
        ...$payload,
        'device_name' => 'Browser',
    ])->assertForbidden();

    expect(OtpChallenge::query()->sole()->consumed_at)
        ->toBeNull();
});

it('rejects web OTP login when already authenticated', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $this->actingAs($user, 'web')
        ->withHeader(
            'Origin',
            'http://localhost:3000',
        )->postJson(
            '/api/auth/login/otp/verify',
            $payload,
        )->assertConflict();

    expect(OtpChallenge::query()->sole()->consumed_at)
        ->toBeNull();
});

it('rejects malformed or injected login fields', function (
    string $field,
    mixed $value,
) {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = [
        ...($this->loginPayload)($user),
        'device_name' => 'Android Phone',
    ];

    $payload[$field] = $value;

    $this->postJson(
        '/api/auth/token/login/otp',
        $payload,
    )->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(OtpChallenge::query()->sole()->consumed_at)
        ->toBeNull();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
})->with([
    ['mobile', 'invalid-mobile'],
    ['context_id', 'invalid-context'],
    ['code', 123456],
    ['code', 'abcdef'],
    ['code', '12345'],
    ['device_name', ''],
    ['device_name', 123],
    ['device_name', str_repeat('a', 101)],
    ['user_id', 1],
    ['purpose', 'registration'],
    ['role', 'site_admin'],
    ['role_id', 5],
    ['status', 'active'],
    ['permissions', ['*']],
]);

it('rolls back OTP consumption when token issuance fails', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    PersonalAccessToken::creating(function () {
        throw new RuntimeException(
            'Simulated token persistence failure.',
        );
    });

    expect(
        fn () => app(OtpAuthenticationService::class)
            ->authenticateForDevice(
                contextId: $payload['context_id'],
                mobile: $payload['mobile'],
                code: $payload['code'],
                deviceName: 'Android Phone',
            ),
    )->toThrow(
        RuntimeException::class,
        'Simulated token persistence failure.',
    );

    $challenge = OtpChallenge::query()->sole();

    expect($challenge->consumed_at)
        ->toBeNull()
        ->and($challenge->secret_verifier)
        ->not->toBeNull();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );

    $this->assertDatabaseCount(
        'refresh_token_families',
        0,
    );

    $this->assertDatabaseCount(
        'refresh_tokens',
        0,
    );
});

it('rejects a previous login OTP after resend', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $previousPayload = ($this->loginPayload)($user);

    $this->travel(60)->seconds();

    $newPayload = ($this->loginPayload)($user);

    $this->postJson('/api/auth/token/login/otp', [
        ...$previousPayload,
        'device_name' => 'Android Phone',
    ])->assertUnauthorized();

    $this->postJson('/api/auth/token/login/otp', [
        ...$newPayload,
        'device_name' => 'Android Phone',
    ])->assertOk();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        1,
    );
});

it('supports session logout after OTP login', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $this->withHeader(
        'Origin',
        'http://localhost:3000',
    )->postJson(
        '/api/auth/login/otp/verify',
        $payload,
    )->assertNoContent();

    $this->postJson('/api/auth/logout')
        ->assertNoContent();

    $this->assertGuest('web');
});

it('supports device logout after OTP login', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $response = $this->postJson(
        '/api/auth/token/login/otp',
        [
            ...$payload,
            'device_name' => 'Android Phone',
        ],
    )->assertOk();

    $token = $response->json('access_token');

    $this->withToken($token)
        ->postJson('/api/auth/token/logout')
        ->assertNoContent();

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/user')
        ->assertUnauthorized();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
});

it('preserves the consumed state of a login OTP after a later resend', function () {
    $user = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $payload = ($this->loginPayload)($user);

    $this->postJson('/api/auth/token/login/otp', [
        ...$payload,

        'device_name' => 'Android Phone',
    ])->assertOk();

    $this->travel(60)->seconds();

    ($this->requestOtp)(
        $user->mobile,
    )->assertOk();

    $previous = OtpChallenge::query()
        ->where(
            'context_id',
            $payload['context_id'],
        )
        ->sole();

    expect($previous->consumed_at)
        ->not->toBeNull()
        ->and($previous->invalidated_at)
        ->toBeNull()
        ->and($previous->secret_verifier)
        ->toBeNull();

    $this->assertDatabaseCount(
        'otp_challenges',
        2,
    );

    $this->assertDatabaseCount(
        'refresh_token_families',
        1,
    );
});
