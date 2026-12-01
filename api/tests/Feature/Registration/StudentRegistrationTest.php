<?php

use App\Authentication\Otp\Contracts\OtpSmsSender;
use App\Authentication\Otp\Services\OtpChallengeService;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Models\OtpChallenge;
use App\Models\Role;
use App\Models\User;
use App\Registration\Services\StudentRegistrationService;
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

    $this->sender = app(OtpSmsSender::class);

    $this->issuer = app(OtpChallengeService::class);

    $this->registration = app(
        StudentRegistrationService::class,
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

    $this->registerStudent = function (
        ?string $code = null,
        ?string $mobile = null,
        ?string $contextId = null,
    ): ?User {
        return $this->registration->register(
            contextId: $contextId ?? $this->issued->contextId,
            mobile: $mobile ?? $this->destination,
            code: $code ?? $this->code,
        );
    };
});

afterEach(function () {
    DB::table('otp_challenges')->delete();

    DB::table('users')->delete();
});

it('registers a student using a valid OTP', function () {
    $user = ($this->registerStudent)();

    expect($user)
        ->toBeInstanceOf(User::class);

    expect($user->mobile)
        ->toBe($this->destination)
        ->and($user->role->code)
        ->toBe('student')
        ->and($user->status)
        ->toBe(UserStatus::Active)
        ->and($user->mobile_verified_at)
        ->not->toBeNull();

    $this->assertDatabaseCount('users', 1);

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'mobile' => $this->destination,
        'status' => 'active',
    ]);
});

it('assigns the student role resolved by its stable code', function () {
    $studentRole = Role::query()
        ->where('code', 'student')
        ->sole();

    $user = ($this->registerStudent)();

    expect($user->role_id)
        ->toBe($studentRole->id);

    expect($user->role->code)
        ->toBe('student');

    $this->assertDatabaseCount('roles', 6);
});

it('creates a mobile-only student account', function () {
    $user = ($this->registerStudent)()->fresh();

    expect($user->name)
        ->toBeNull()
        ->and($user->email)
        ->toBeNull()
        ->and($user->password)
        ->toBeNull()
        ->and($user->email_verified_at)
        ->toBeNull()
        ->and($user->remember_token)
        ->toBeNull();
});

it('records the mobile verification timestamp', function () {
    $user = ($this->registerStudent)();

    expect($user->mobile_verified_at->timestamp)
        ->toBe(now()->timestamp);
});

it('does not automatically approve identity verification', function () {
    $user = ($this->registerStudent)();

    expect(
        $user->identityVerificationCases()->exists(),
    )->toBeFalse();

    $this->assertDatabaseCount(
        'identity_verification_cases',
        0,
    );
});

it('does not automatically issue authentication tokens', function () {
    ($this->registerStudent)();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );

    $this->assertDatabaseCount(
        'refresh_token_families',
        0,
    );
});

it('consumes the OTP when registration succeeds', function () {
    ($this->registerStudent)();

    $challenge = $this->challenge->fresh();

    expect($challenge->consumed_at)
        ->not->toBeNull()
        ->and($challenge->secret_verifier)
        ->toBeNull()
        ->and($challenge->invalidated_at)
        ->toBeNull();
});

it('prevents registration OTP replay', function () {
    expect(($this->registerStudent)())
        ->toBeInstanceOf(User::class);

    expect(($this->registerStudent)())
        ->toBeNull();

    $this->assertDatabaseCount('users', 1);
});

it('rejects invalid OTP codes and persists failed attempts', function () {
    expect(
        ($this->registerStudent)(
            code: $this->wrongCode,
        ),
    )->toBeNull();

    $this->assertDatabaseCount('users', 0);

    expect($this->challenge->fresh()->attempts)
        ->toBe(1)
        ->and($this->challenge->fresh()->consumed_at)
        ->toBeNull();
});

it('allows successful registration after an incorrect OTP attempt', function () {
    expect(
        ($this->registerStudent)(
            code: $this->wrongCode,
        ),
    )->toBeNull();

    expect(($this->registerStudent)())
        ->toBeInstanceOf(User::class);

    expect($this->challenge->fresh()->attempts)
        ->toBe(1);

    $this->assertDatabaseCount('users', 1);
});

it('rejects registration after the maximum OTP attempts', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        expect(
            ($this->registerStudent)(
                code: $this->wrongCode,
            ),
        )->toBeNull();
    }

    expect(($this->registerStudent)())
        ->toBeNull();

    expect($this->challenge->fresh()->attempts)
        ->toBe(5)
        ->and($this->challenge->fresh()->invalidated_at)
        ->not->toBeNull()
        ->and($this->challenge->fresh()->secret_verifier)
        ->toBeNull();

    $this->assertDatabaseCount('users', 0);
});

it('rejects registration using an expired OTP', function () {
    $this->travel(120)->seconds();

    expect(($this->registerStudent)())
        ->toBeNull();

    expect($this->challenge->fresh()->invalidated_at)
        ->not->toBeNull();

    $this->assertDatabaseCount('users', 0);
});

it('rejects a different mobile destination', function () {
    expect(
        ($this->registerStudent)(
            mobile: '+12025550124',
        ),
    )->toBeNull();

    expect($this->challenge->fresh()->attempts)
        ->toBe(0);

    $this->assertDatabaseCount('users', 0);
});

it('rejects invalid mobile numbers', function () {
    expect(
        ($this->registerStudent)(
            mobile: 'invalid-mobile',
        ),
    )->toBeNull();

    $this->assertDatabaseCount('users', 0);
});

it('normalizes the mobile destination before registration', function () {
    $user = ($this->registerStudent)(
        mobile: ' '.$this->destination.' ',
    );

    expect($user->mobile)
        ->toBe($this->destination);
});

it('rejects unknown registration contexts', function () {
    expect(
        ($this->registerStudent)(
            contextId: (string) Str::uuid(),
        ),
    )->toBeNull();

    $this->assertDatabaseCount('users', 0);
});

it('rejects a registration challenge invalidated by resend', function () {
    $this->travel(60)->seconds();

    $this->issuer->issue(
        $this->destination,
        OtpPurpose::Registration,
    );

    expect(($this->registerStudent)())
        ->toBeNull();

    $this->assertDatabaseCount('users', 0);
});

it('does not accept a login OTP for student registration', function () {
    $user = User::factory()->create([
        'mobile' => '+12025550124',
        'mobile_verified_at' => now(),
        'status' => UserStatus::Active,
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
        ($this->registerStudent)(
            code: $loginCode,
            mobile: $user->mobile,
            contextId: $loginChallenge->contextId,
        ),
    )->toBeNull();

    $this->assertDatabaseCount('users', 1);

    $this->assertDatabaseHas('otp_challenges', [
        'context_id' => $loginChallenge->contextId,
        'consumed_at' => null,
    ]);
});

it('rejects duplicate registration without returning the existing user', function () {
    $existingUser = User::factory()->create([
        'mobile' => $this->destination,
    ]);

    $originalAttributes = $existingUser->fresh()->getRawOriginal();
    expect(($this->registerStudent)())->toBeNull();
    $this->assertDatabaseCount('users', 1);
    expect($existingUser->fresh()->getRawOriginal())->toBe($originalAttributes);
    expect($this->challenge->fresh()->consumed_at)->not->toBeNull()->and($this->challenge->fresh()->secret_verifier)->toBeNull();
});

it('does not modify existing privileged accounts during registration', function (
    string $roleCode,
) {
    $role = Role::query()
        ->where('code', $roleCode)
        ->sole();

    $existingUser = User::factory()
        ->forRole($role)
        ->create([
            'mobile' => $this->destination,
        ]);

    expect(($this->registerStudent)())
        ->toBeNull();

    expect($existingUser->fresh()->role->code)
        ->toBe($roleCode);

    $this->assertDatabaseCount('users', 1);
})->with([
    'teacher',
    'education',
    'store_management',
    'site_admin',
    'support',
]);

it('rolls back OTP consumption when the student role is missing', function () {
    Role::query()
        ->where('code', 'student')
        ->delete();

    expect(
        fn () => ($this->registerStudent)(),
    )->toThrow(
        LogicException::class,
        'The student role is not configured.',
    );

    $this->assertDatabaseCount('users', 0);

    expect($this->challenge->fresh()->consumed_at)
        ->toBeNull()
        ->and($this->challenge->fresh()->secret_verifier)
        ->not->toBeNull();

    $this->seed(RoleSeeder::class);

    expect(($this->registerStudent)())
        ->toBeInstanceOf(User::class);
});

it('rolls back OTP consumption when user persistence fails', function () {
    User::creating(function () {
        throw new RuntimeException(
            'Simulated student persistence failure.',
        );
    });

    expect(
        fn () => ($this->registerStudent)(),
    )->toThrow(
        RuntimeException::class,
        'Simulated student persistence failure.',
    );

    $this->assertDatabaseCount('users', 0);

    expect($this->challenge->fresh()->consumed_at)
        ->toBeNull()
        ->and($this->challenge->fresh()->secret_verifier)
        ->not->toBeNull();
});

it('rolls back the registration when a model event cancels user creation', function () {
    User::creating(fn () => false);

    expect(
        fn () => ($this->registerStudent)(),
    )->toThrow(
        LogicException::class,
        'Unable to persist the student account.',
    );

    $this->assertDatabaseCount('users', 0);

    expect($this->challenge->fresh()->consumed_at)
        ->toBeNull()
        ->and($this->challenge->fresh()->secret_verifier)
        ->not->toBeNull();
});

it('rejects registration inside an existing transaction', function () {
    expect(
        fn () => DB::transaction(
            fn () => ($this->registerStudent)(),
        ),
    )->toThrow(
        LogicException::class,
        'Student registration must run outside an existing transaction.',
    );

    $this->assertDatabaseCount('users', 0);
});

it('rolls back both the inserted user and OTP consumption after a persistence error', function () {
    User::created(function () {
        throw new RuntimeException(
            'Simulated post-insert failure.',
        );
    });

    expect(
        fn () => ($this->registerStudent)(),
    )->toThrow(
        RuntimeException::class,
        'Simulated post-insert failure.',
    );

    $this->assertDatabaseCount('users', 0);

    expect($this->challenge->fresh()->consumed_at)
        ->toBeNull()
        ->and($this->challenge->fresh()->secret_verifier)
        ->not->toBeNull();
});
