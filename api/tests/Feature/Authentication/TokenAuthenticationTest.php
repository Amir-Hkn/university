<?php

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'sanctum.expiration' => 15,
        'sanctum.stateful' => ['localhost:3000'],
    ]);
});

it('issues a personal access token', function () {
    $user = User::factory()->create([
        'password' => 'secret-password',
    ]);

    $response = $this->postJson('/api/auth/token/login', [
        'identifier' => $user->email,
        'password' => 'secret-password',
        'device_name' => 'Android Phone',
    ]);

    $response
        ->assertOk()
        ->assertJsonStructure([
            'access_token',
            'token_type',
            'expires_at',
        ])
        ->assertJsonPath('token_type', 'Bearer')
        ->assertCookieMissing(config('session.cookie'));

    $this->assertGuest('web');

    $this->assertDatabaseCount(
        'personal_access_tokens',
        1,
    );

    $token = $user->tokens()->sole();

    expect($token->name)->toBe('Android Phone');

    expect($token->expires_at)->not->toBeNull();

    expect(
        $response->headers->hasCacheControlDirective('no-store')
    )->toBeTrue();
});

it('stores only the hashed access token', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/auth/token/login', [
        'identifier' => $user->email,
        'password' => 'password',
        'device_name' => 'Android Phone',
    ])->assertOk();

    $plainTextToken = $response->json('access_token');

    [, $secret] = explode('|', $plainTextToken, 2);

    $storedToken = $user->tokens()->sole();

    expect($storedToken->token)
        ->not->toBe($plainTextToken)
        ->not->toBe($secret)
        ->toBe(hash('sha256', $secret));
});

it('issues a token using mobile and password', function () {
    $user = User::factory()->create();

    $this->postJson('/api/auth/token/login', [
        'identifier' => $user->mobile,
        'password' => 'password',
        'device_name' => 'Android Phone',
    ])->assertOk();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        1,
    );
});

it('requires a valid device name', function ($deviceName) {
    $user = User::factory()->create();

    $this->postJson('/api/auth/token/login', [
        'identifier' => $user->email,
        'password' => 'password',
        'device_name' => $deviceName,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('device_name');

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
})->with([
    'missing value' => [null],
    'empty string' => [''],
    'invalid type' => [12345],
    'oversized name' => [str_repeat('a', 101)],
]);

it('rejects invalid credentials', function () {
    $user = User::factory()->create();

    $this->postJson('/api/auth/token/login', [
        'identifier' => $user->email,
        'password' => 'wrong-password',
        'device_name' => 'Android Phone',
    ])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Authentication failed.');

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
});

it('rejects suspended users', function () {
    $user = User::factory()->suspended()->create();

    $this->postJson('/api/auth/token/login', [
        'identifier' => $user->email,
        'password' => 'password',
        'device_name' => 'Android Phone',
    ])->assertUnauthorized();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
});

it('rejects token issuance from stateful requests', function () {
    $user = User::factory()->create();

    $this->withHeader('Origin', 'http://localhost:3000')
        ->postJson('/api/auth/token/login', [
            'identifier' => $user->email,
            'password' => 'password',
            'device_name' => 'Browser',
        ])
        ->assertForbidden();

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
});

it('authenticates using a valid bearer token', function () {
    $user = User::factory()->create();

    $token = $user->createToken('Android Phone');

    $this->withToken($token->plainTextToken)
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $user->id)
        ->assertJsonMissingPath('password')
        ->assertJsonMissingPath('remember_token');
});

it('rejects an invalid bearer token', function () {
    $this->withToken('invalid-access-token')
        ->getJson('/api/user')
        ->assertUnauthorized();
});

it('rejects requests without authentication', function () {
    $this->getJson('/api/user')
        ->assertUnauthorized();
});

it('rejects suspended accounts with valid tokens', function () {
    $user = User::factory()->create();

    $token = $user->createToken('Android Phone');

    $user->status = UserStatus::Suspended;
    $user->save();

    $this->withToken($token->plainTextToken)
        ->getJson('/api/user')
        ->assertForbidden();
});

it('rejects suspended accounts with valid sessions', function () {
    $user = User::factory()->suspended()->create();

    $this->actingAs($user, 'web')
        ->getJson('/api/user')
        ->assertForbidden();
});

it('issues access tokens with the configured lifetime', function () {
    $this->freezeTime();

    $user = User::factory()->create();

    $this->postJson('/api/auth/token/login', [
        'identifier' => $user->email,
        'password' => 'password',
        'device_name' => 'Android Phone',
    ])->assertOk();

    $token = $user->tokens()->sole();

    expect($token->expires_at->timestamp)
        ->toBe(now()->addMinutes(15)->timestamp);
});

it('rejects tokens with an expired expires_at value', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Android Phone',
        ['*'],
        now()->subMinute(),
    );

    $this->withToken($token->plainTextToken)
        ->getJson('/api/user')
        ->assertUnauthorized();
});

it('rejects tokens older than the configured lifetime', function () {
    $user = User::factory()->create();

    $token = $user->createToken('Android Phone');

    $this->travel(16)->minutes();

    $this->withToken($token->plainTextToken)
        ->getJson('/api/user')
        ->assertUnauthorized();
});

it('revokes the current personal access token', function () {
    $user = User::factory()->create();

    $token = $user->createToken('Android Phone');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/auth/token/logout')
        ->assertNoContent();

    $this->assertDatabaseMissing(
        'personal_access_tokens',
        ['id' => $token->accessToken->id],
    );

    Auth::forgetGuards();

    $this->withToken($token->plainTextToken)
        ->getJson('/api/user')
        ->assertUnauthorized();
});

it('preserves tokens belonging to other devices', function () {
    $user = User::factory()->create();

    $firstToken = $user->createToken('Android Phone');

    $secondToken = $user->createToken('Android Tablet');

    $this->withToken($firstToken->plainTextToken)
        ->postJson('/api/auth/token/logout')
        ->assertNoContent();

    $this->assertDatabaseMissing(
        'personal_access_tokens',
        ['id' => $firstToken->accessToken->id],
    );

    $this->assertDatabaseHas(
        'personal_access_tokens',
        ['id' => $secondToken->accessToken->id],
    );

    Auth::forgetGuards();

    $this->withToken($secondToken->plainTextToken)
        ->getJson('/api/user')
        ->assertOk();
});

it('rejects token logout without authentication', function () {
    $this->postJson('/api/auth/token/logout')
        ->assertUnauthorized();
});

it('rejects session authentication for token logout', function () {
    $user = User::factory()->create();

    $token = $user->createToken('Android Phone');

    $this->actingAs($user, 'web')
        ->postJson('/api/auth/token/logout')
        ->assertForbidden();

    $this->assertDatabaseHas(
        'personal_access_tokens',
        ['id' => $token->accessToken->id],
    );
});

it('limits repeated token login attempts', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/auth/token/login', [
            'identifier' => 'unknown@example.com',
            'password' => 'wrong-password',
            'device_name' => 'Android Phone',
        ])->assertUnauthorized();
    }

    $this->postJson('/api/auth/token/login', [
        'identifier' => 'unknown@example.com',
        'password' => 'wrong-password',
        'device_name' => 'Android Phone',
    ])->assertStatus(429);
});

it('shares the login rate limit with session authentication', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/auth/token/login', [
            'identifier' => 'unknown@example.com',
            'password' => 'wrong-password',
            'device_name' => 'Android Phone',
        ])->assertUnauthorized();
    }

    $this->withHeader('Origin', 'http://localhost:3000')
        ->postJson('/api/auth/login', [
            'identifier' => 'unknown@example.com',
            'password' => 'wrong-password',
        ])
        ->assertStatus(429);
});
