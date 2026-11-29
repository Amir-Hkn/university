<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

it('limits login attempts from the same ip address', function () {
    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.10',
    ]);

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $this->postJson('/api/auth/token/login', [
            'identifier' => "unknown{$attempt}@example.com",
            'password' => 'wrong-password',
            'device_name' => 'Android Phone',
        ])->assertUnauthorized();
    }

    $this->postJson('/api/auth/token/login', [
        'identifier' => 'another@example.com',
        'password' => 'wrong-password',
        'device_name' => 'Android Phone',
    ])
        ->assertStatus(429)
        ->assertHeader('Retry-After');
});

it('limits login attempts against the same identifier across different ips', function () {
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->withServerVariables([
            'REMOTE_ADDR' => "192.0.2.{$attempt}",
        ])->postJson('/api/auth/token/login', [
            'identifier' => 'student@example.com',
            'password' => 'wrong-password',
            'device_name' => 'Android Phone',
        ])->assertUnauthorized();
    }

    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.100',
    ])->postJson('/api/auth/token/login', [
        'identifier' => 'student@example.com',
        'password' => 'wrong-password',
        'device_name' => 'Android Phone',
    ])->assertStatus(429);
});

it('normalizes login identifiers when applying rate limits', function () {
    $identifiers = [
        'student@example.com',
        'STUDENT@example.com',
        'student@EXAMPLE.COM',
        ' Student@Example.com ',
        'STUDENT@EXAMPLE.COM',
    ];

    foreach ($identifiers as $identifier) {
        $this->postJson('/api/auth/token/login', [
            'identifier' => $identifier,
            'password' => 'wrong-password',
            'device_name' => 'Android Phone',
        ])->assertUnauthorized();
    }

    $this->postJson('/api/auth/token/login', [
        'identifier' => 'student@example.com',
        'password' => 'wrong-password',
        'device_name' => 'Android Phone',
    ])->assertStatus(429);
});


it('isolates login rate limits between different identifiers', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/auth/token/login', [
            'identifier' => 'first@example.com',
            'password' => 'wrong-password',
            'device_name' => 'Android Phone',
        ])->assertUnauthorized();
    }

    $this->postJson('/api/auth/token/login', [
        'identifier' => 'first@example.com',
        'password' => 'wrong-password',
        'device_name' => 'Android Phone',
    ])->assertStatus(429);

    $this->postJson('/api/auth/token/login', [
        'identifier' => 'second@example.com',
        'password' => 'wrong-password',
        'device_name' => 'Android Phone',
    ])->assertUnauthorized();
});

it('allows login attempts after the rate limit expires', function () {
    $this->freezeTime();

    $payload = [
        'identifier' => 'student@example.com',
        'password' => 'wrong-password',
        'device_name' => 'Android Phone',
    ];

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/auth/token/login', $payload)
            ->assertUnauthorized();
    }

    $this->postJson('/api/auth/token/login', $payload)
        ->assertStatus(429);

    $this->travel(61)->seconds();

    $this->postJson('/api/auth/token/login', $payload)
        ->assertUnauthorized();

    $this->travelBack();
});

it('limits repeated refresh token requests', function () {
    $payload = [
        'refresh_token' => str_repeat('a', 64),
    ];

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->postJson('/api/auth/token/refresh', $payload)
            ->assertUnauthorized();
    }

    $this->postJson('/api/auth/token/refresh', $payload)
        ->assertStatus(429)
        ->assertHeader('Retry-After');
});

it('limits refresh token requests across different ips', function () {
    $payload = [
        'refresh_token' => str_repeat('b', 64),
    ];

    for ($attempt = 1; $attempt <= 10; $attempt++) {
        $this->withServerVariables([
            'REMOTE_ADDR' => "192.0.2.{$attempt}",
        ])->postJson('/api/auth/token/refresh', $payload)
            ->assertUnauthorized();
    }

    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.100',
    ])->postJson('/api/auth/token/refresh', $payload)
        ->assertStatus(429);
});

it('does not block token revocation when the refresh limit is exceeded', function () {
    $payload = [
        'refresh_token' => str_repeat('a', 64),
    ];

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->postJson('/api/auth/token/refresh', $payload)
            ->assertUnauthorized();
    }

    $this->postJson('/api/auth/token/refresh', $payload)
        ->assertStatus(429);

    $this->postJson('/api/auth/token/revoke', $payload)
        ->assertNoContent();
});

it('limits repeated refresh token revocation requests', function () {
    $payload = [
        'refresh_token' => str_repeat('a', 64),
    ];

    for ($attempt = 0; $attempt < 30; $attempt++) {
        $this->postJson('/api/auth/token/revoke', $payload)
            ->assertNoContent();
    }

    $this->postJson('/api/auth/token/revoke', $payload)
        ->assertStatus(429);
});

it('limits authenticated api requests per user', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'web');

    for ($attempt = 0; $attempt < 60; $attempt++) {
        $this->getJson('/api/user')
            ->assertOk();
    }

    $this->getJson('/api/user')
        ->assertStatus(429)
        ->assertHeader('Retry-After');
});


it('isolates authenticated api rate limits between users', function () {
    $firstUser = User::factory()->create();
    $secondUser = User::factory()->create();

    $this->actingAs($firstUser, 'web');

    for ($attempt = 0; $attempt < 60; $attempt++) {
        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('id', $firstUser->id);
    }

    $this->getJson('/api/user')
        ->assertStatus(429);

    Auth::forgetGuards();

    $this->actingAs($secondUser, 'web')
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $secondUser->id);

    Auth::forgetGuards();

    $this->actingAs($firstUser, 'web')
        ->getJson('/api/user')
        ->assertStatus(429);
});

it('handles malformed login identifiers safely', function () {
    $this->postJson('/api/auth/token/login', [
        'identifier' => ['invalid'],
        'password' => 'wrong-password',
        'device_name' => 'Android Phone',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('identifier');
});

it('handles malformed refresh tokens safely', function () {
    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => ['invalid'],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('refresh_token');
});
