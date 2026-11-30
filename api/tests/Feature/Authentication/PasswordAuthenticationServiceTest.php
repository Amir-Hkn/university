<?php

use App\Authentication\Data\LoginCredentials;
use App\Authentication\Exceptions\AuthenticationFailedException;
use App\Authentication\Services\PasswordAuthenticationService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->service = app(
        PasswordAuthenticationService::class
    );
});

it('authenticates a user using email and password', function () {
    $user = User::factory()->create([
        'email' => 'student@example.com',
        'password' => 'secret-password',
    ]);

    $credentials = LoginCredentials::from(
        'student@example.com',
        'secret-password',
    );

    $authenticatedUser = $this->service
        ->authenticate($credentials);

    expect($authenticatedUser->is($user))
        ->toBeTrue();
});

it('authenticates a user using mobile and password', function () {
    $user = User::factory()->create([
        'mobile' => '+989121234567',
        'password' => 'secret-password',
    ]);

    $credentials = LoginCredentials::from(
        '+989121234567',
        'secret-password',
    );

    $authenticatedUser = $this->service
        ->authenticate($credentials);

    expect($authenticatedUser->is($user))
        ->toBeTrue();
});

it('authenticates using a normalized email address', function () {
    $user = User::factory()->create([
        'email' => 'student@example.com',
        'password' => 'secret-password',
    ]);

    $credentials = LoginCredentials::from(
        '  STUDENT@EXAMPLE.COM  ',
        'secret-password',
    );

    expect(
        $this->service->authenticate($credentials)->is($user)
    )->toBeTrue();
});

it('rejects an incorrect password', function () {
    $user = User::factory()->create([
        'password' => 'secret-password',
    ]);

    $credentials = LoginCredentials::from(
        $user->email,
        'incorrect-password',
    );

    expect(
        fn () => $this->service->authenticate($credentials)
    )->toThrow(
        AuthenticationFailedException::class,
        'Authentication failed.',
    );
});

it('rejects credentials for an unknown user', function () {
    $credentials = LoginCredentials::from(
        'unknown@example.com',
        'secret-password',
    );

    expect(
        fn () => $this->service->authenticate($credentials)
    )->toThrow(
        AuthenticationFailedException::class,
        'Authentication failed.',
    );
});

it('rejects suspended users', function () {
    $user = User::factory()
        ->suspended()
        ->create([
            'password' => 'secret-password',
        ]);

    $credentials = LoginCredentials::from(
        $user->email,
        'secret-password',
    );

    expect(
        fn () => $this->service->authenticate($credentials)
    )->toThrow(
        AuthenticationFailedException::class,
        'Authentication failed.',
    );
});

it('rejects password authentication for users without passwords', function () {
    $user = User::factory()->create([
        'email' => null,
        'email_verified_at' => null,
        'mobile' => '+989121234567',
        'password' => null,
    ]);

    $credentials = LoginCredentials::from(
        $user->mobile,
        'secret-password',
    );

    expect(
        fn () => $this->service->authenticate($credentials)
    )->toThrow(
        AuthenticationFailedException::class,
        'Authentication failed.',
    );
});

it('authenticates an active user without an identity verification case', function () {
    $user = User::factory()->create([
        'password' => 'secret-password',
    ]);

    expect($user->identityVerificationCases()->exists())
        ->toBeFalse();

    $credentials = LoginCredentials::from(
        $user->email,
        'secret-password',
    );

    expect(
        $this->service->authenticate($credentials)->is($user)
    )->toBeTrue();
});

it('does not log the user into the session guard', function () {
    $user = User::factory()->create([
        'password' => 'secret-password',
    ]);

    $credentials = LoginCredentials::from(
        $user->email,
        'secret-password',
    );

    $this->service->authenticate($credentials);

    expect(Auth::guard('web')->guest())
        ->toBeTrue();
});

it('does not issue personal access tokens', function () {
    $user = User::factory()->create([
        'password' => 'secret-password',
    ]);

    $credentials = LoginCredentials::from(
        $user->email,
        'secret-password',
    );

    $this->service->authenticate($credentials);

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
});
