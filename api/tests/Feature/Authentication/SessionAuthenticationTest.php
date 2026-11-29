<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'sanctum.stateful' => ['localhost:3000'],
    ]);

    $this->withHeader(
        'Origin',
        'http://localhost:3000',
    );
});

it('logs in using email and password', function () {
    $user = User::factory()->create([
        'password' => 'secret-password',
    ]);

    $this->postJson('/api/auth/login', [
        'identifier' => $user->email,
        'password' => 'secret-password',
    ])
        ->assertNoContent()
        ->assertCookie(config('session.cookie'));

    $this->assertAuthenticatedAs($user, 'web');

    $this->assertDatabaseCount(
        'personal_access_tokens',
        0,
    );
});

it('logs in using mobile and password', function () {
    $user = User::factory()->create([
        'password' => 'secret-password',
    ]);

    $this->postJson('/api/auth/login', [
        'identifier' => $user->mobile,
        'password' => 'secret-password',
    ])->assertNoContent();

    $this->assertAuthenticatedAs($user, 'web');
});

it('normalizes email identifiers', function () {
    $user = User::factory()->create([
        'email' => 'student@example.com',
        'password' => 'secret-password',
    ]);

    $this->postJson('/api/auth/login', [
        'identifier' => ' STUDENT@EXAMPLE.COM ',
        'password' => 'secret-password',
    ])->assertNoContent();

    $this->assertAuthenticatedAs($user, 'web');
});

it('rejects invalid login input', function (
    array $payload,
    string $field,
) {
    $this->postJson(
        '/api/auth/login',
        $payload,
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    $this->assertGuest('web');
})->with([
    'missing identifier' => [
        ['password' => 'secret-password'],
        'identifier',
    ],
    'missing password' => [
        ['identifier' => 'student@example.com'],
        'password',
    ],
    'invalid identifier' => [
        [
            'identifier' => 'invalid-identifier',
            'password' => 'secret-password',
        ],
        'identifier',
    ],
    'invalid mobile format' => [
        [
            'identifier' => '09121234567',
            'password' => 'secret-password',
        ],
        'identifier',
    ],
    'non-string password' => [
        [
            'identifier' => 'student@example.com',
            'password' => 12345678,
        ],
        'password',
    ],
    'oversized identifier' => [
        [
            'identifier' => str_repeat('a', 255),
            'password' => 'secret-password',
        ],
        'identifier',
    ],
    'oversized password' => [
        [
            'identifier' => 'student@example.com',
            'password' => str_repeat('a', 1025),
        ],
        'password',
    ],
]);

it('rejects an incorrect password', function () {
    $user = User::factory()->create([
        'password' => 'secret-password',
    ]);

    $this->postJson('/api/auth/login', [
        'identifier' => $user->email,
        'password' => 'incorrect-password',
    ])
        ->assertUnauthorized()
        ->assertJsonPath(
            'message',
            'Authentication failed.',
        );

    $this->assertGuest('web');
});

it('rejects an unknown user', function () {
    $this->postJson('/api/auth/login', [
        'identifier' => 'unknown@example.com',
        'password' => 'secret-password',
    ])
        ->assertUnauthorized()
        ->assertJsonPath(
            'message',
            'Authentication failed.',
        );

    $this->assertGuest('web');
});

it('rejects suspended users', function () {
    $user = User::factory()
        ->suspended()
        ->create([
            'password' => 'secret-password',
        ]);

    $this->postJson('/api/auth/login', [
        'identifier' => $user->email,
        'password' => 'secret-password',
    ])
        ->assertUnauthorized()
        ->assertJsonPath(
            'message',
            'Authentication failed.',
        );

    $this->assertGuest('web');
});

it('rejects users without passwords', function () {
    $user = User::factory()->create([
        'password' => null,
        'email' => null,
        'email_verified_at' => null,
    ]);

    $this->postJson('/api/auth/login', [
        'identifier' => $user->mobile,
        'password' => 'secret-password',
    ])
        ->assertUnauthorized()
        ->assertJsonPath(
            'message',
            'Authentication failed.',
        );

    $this->assertGuest('web');
});

it('rejects non-stateful login requests', function () {
    $user = User::factory()->create([
        'password' => 'secret-password',
    ]);

    $this->withHeader(
        'Origin',
        'https://untrusted.example',
    )->postJson('/api/auth/login', [
        'identifier' => $user->email,
        'password' => 'secret-password',
    ])->assertForbidden();

    $this->assertGuest('web');
});

it('regenerates the session id after login', function () {
    $user = User::factory()->create([
        'password' => 'secret-password',
    ]);

    $this->withSession([
        'session-marker' => 'before-login',
    ]);

    $oldSessionId = session()->getId();

    $this->withCookie(
        config('session.cookie'),
        $oldSessionId,
    )->postJson('/api/auth/login', [
        'identifier' => $user->email,
        'password' => 'secret-password',
    ])->assertNoContent();

    expect(session()->getId())
        ->not->toBe($oldSessionId);

    $this->assertAuthenticatedAs($user, 'web');
});

it('rejects login when already authenticated', function () {
    $user = User::factory()->create();

    $anotherUser = User::factory()->create([
        'password' => 'secret-password',
    ]);

    $this->actingAs($user, 'web')
        ->postJson('/api/auth/login', [
            'identifier' => $anotherUser->email,
            'password' => 'secret-password',
        ])->assertConflict();

    $this->assertAuthenticatedAs($user, 'web');
});

it('returns the authenticated session user', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'web')
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $user->id)
        ->assertJsonMissingPath('password')
        ->assertJsonMissingPath('remember_token');
});

it('rejects unauthenticated user requests', function () {
    $this->getJson('/api/user')
        ->assertUnauthorized();
});

it('logs out the authenticated user', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'web')
        ->postJson('/api/auth/logout')
        ->assertNoContent();

    $this->assertGuest('web');
});

it('invalidates the session and regenerates the csrf token', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'web')
        ->withSession([
            'session-marker' => 'authenticated',
        ]);

    $oldSessionId = session()->getId();
    $oldCsrfToken = session()->token();

    $this->withCookie(
        config('session.cookie'),
        $oldSessionId,
    )->postJson('/api/auth/logout')
        ->assertNoContent()
        ->assertSessionMissing('session-marker');

    expect(session()->getId())
        ->not->toBe($oldSessionId);

    expect(session()->token())
        ->not->toBe($oldCsrfToken);

    $this->assertGuest('web');
});

it('rejects logout requests from guests', function () {
    $this->postJson('/api/auth/logout')
        ->assertUnauthorized();
});

it('rejects token-only authentication for session logout', function () {
    $user = User::factory()->create();

    $token = $user->createToken('android-phone');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/auth/logout')
        ->assertUnauthorized();

    $this->assertDatabaseHas(
        'personal_access_tokens',
        ['id' => $token->accessToken->id],
    );
});

it('preserves personal access tokens during session logout', function () {
    $user = User::factory()->create();

    $token = $user->createToken('android-phone');

    $this->actingAs($user, 'web')
        ->postJson('/api/auth/logout')
        ->assertNoContent();

    $this->assertDatabaseHas(
        'personal_access_tokens',
        ['id' => $token->accessToken->id],
    );
});

it('limits repeated login attempts', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/auth/login', [
            'identifier' => 'unknown@example.com',
            'password' => 'incorrect-password',
        ])->assertUnauthorized();
    }

    $this->postJson('/api/auth/login', [
        'identifier' => 'unknown@example.com',
        'password' => 'incorrect-password',
    ])->assertStatus(429);

    $this->assertGuest('web');
});
