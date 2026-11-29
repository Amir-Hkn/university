<?php

use App\Authentication\Services\RefreshTokenService;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Illuminate\Database\QueryException;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'sanctum.expiration' => 15,
        'sanctum.stateful' => ['localhost:3000'],
        'mobile_auth.refresh_lifetime_days' => 30,
    ]);
});

function loginForRefreshTest(TestCase $test, User $user, string $deviceName = 'Android Phone',): array {
    return $test->postJson('/api/auth/token/login', [
        'identifier' => $user->email,
        'password' => 'password',
        'device_name' => $deviceName,
    ])->assertOk()->json();
}

it('issues an access and refresh token pair', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/auth/token/login', [
        'identifier' => $user->email,
        'password' => 'password',
        'device_name' => 'Android Phone',
    ]);

    $response
        ->assertOk()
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
        $response->headers->hasCacheControlDirective('no-store')
    )->toBeTrue();

    $this->assertDatabaseCount('refresh_token_families', 1);
    $this->assertDatabaseCount('refresh_tokens', 1);
    $this->assertDatabaseCount('personal_access_tokens', 1);
});

it('stores only the hashed refresh token', function () {
    $user = User::factory()->create();

    $tokens = loginForRefreshTest($this, $user);

    $storedToken = DB::table('refresh_tokens')->first();

    expect($tokens['refresh_token'])->toHaveLength(64);

    expect($storedToken->token_hash)
        ->not->toBe($tokens['refresh_token'])
        ->toBe(hash('sha256', $tokens['refresh_token']));
});

it('creates an independent token family for each login', function () {
    $user = User::factory()->create();

    loginForRefreshTest($this, $user, 'Android Phone');
    loginForRefreshTest($this, $user, 'Android Tablet');

    $this->assertDatabaseCount('refresh_token_families', 2);
    $this->assertDatabaseCount('refresh_tokens', 2);
    $this->assertDatabaseCount('personal_access_tokens', 2);
});

it('rotates access and refresh tokens', function () {
    $user = User::factory()->create();

    $old = loginForRefreshTest($this, $user);

    $new = $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $old['refresh_token'],
    ])
        ->assertOk()
        ->json();

    expect($new['access_token'])
        ->not->toBe($old['access_token']);

    expect($new['refresh_token'])
        ->not->toBe($old['refresh_token']);

    $this->assertDatabaseCount('refresh_token_families', 1);
    $this->assertDatabaseCount('refresh_tokens', 2);
    $this->assertDatabaseCount('personal_access_tokens', 1);

    $oldRecord = DB::table('refresh_tokens')
        ->where('token_hash', hash('sha256', $old['refresh_token']))
        ->first();

    expect($oldRecord->consumed_at)->not->toBeNull();

    $this->withToken($old['access_token'])
        ->getJson('/api/user')
        ->assertUnauthorized();

    Auth::forgetGuards();

    $this->withToken($new['access_token'])
        ->getJson('/api/user')
        ->assertOk();
});

it('refreshes an expired access token', function () {
    $user = User::factory()->create();

    $tokens = loginForRefreshTest($this, $user);

    $this->travel(16)->minutes();

    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $tokens['refresh_token'],
    ])->assertOk();
});

it('preserves the absolute family expiration during rotation', function () {
    $this->freezeTime();

    $user = User::factory()->create();

    $old = loginForRefreshTest($this, $user);

    $this->travel(10)->days();

    $new = $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $old['refresh_token'],
    ])->assertOk()->json();

    expect(Carbon::parse($new['refresh_expires_at'])->timestamp)
        ->toBe(Carbon::parse($old['refresh_expires_at'])->timestamp);
});

it('does not issue access tokens beyond the family deadline', function () {
    $this->freezeTime();

    $user = User::factory()->create();

    $old = loginForRefreshTest($this, $user);

    $this->travel(30 * 24 * 60 - 5)->minutes();

    $new = $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $old['refresh_token'],
    ])->assertOk()->json();

    expect(Carbon::parse($new['expires_at'])->timestamp)
        ->toBe(Carbon::parse($new['refresh_expires_at'])->timestamp);
});

it('revokes the token family when a consumed token is reused', function () {
    $user = User::factory()->create();

    $first = loginForRefreshTest($this, $user);

    $second = $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $first['refresh_token'],
    ])->assertOk()->json();

    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $first['refresh_token'],
    ])->assertUnauthorized();

    $family = DB::table('refresh_token_families')->first();

    expect($family->revoked_at)->not->toBeNull();

    $this->assertDatabaseCount('personal_access_tokens', 0);

    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $second['refresh_token'],
    ])->assertUnauthorized();

    $this->withToken($second['access_token'])
        ->getJson('/api/user')
        ->assertUnauthorized();
});

it('does not revoke other device families during reuse detection', function () {
    $user = User::factory()->create();

    $phone = loginForRefreshTest($this, $user, 'Phone');
    $tablet = loginForRefreshTest($this, $user, 'Tablet');

    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $phone['refresh_token'],
    ])->assertOk();

    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $phone['refresh_token'],
    ])->assertUnauthorized();

    $this->assertDatabaseCount('personal_access_tokens', 1);

    $this->withToken($tablet['access_token'])
        ->getJson('/api/user')
        ->assertOk();
});

it('rejects expired refresh token families', function () {
    $user = User::factory()->create();

    $tokens = loginForRefreshTest($this, $user);

    $this->travel(31)->days();

    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $tokens['refresh_token'],
    ])->assertUnauthorized();
});

it('rejects unknown refresh tokens', function () {
    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => bin2hex(random_bytes(32)),
    ])->assertUnauthorized();
});

it('rejects invalid refresh token input', function ($token) {
    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $token,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('refresh_token');
})->with([
    'null' => [null],
    'empty' => [''],
    'short' => ['invalid'],
    'invalid format' => [str_repeat('z', 64)],
    'too long' => [str_repeat('a', 65)],
]);

it('rejects refresh tokens belonging to suspended users', function () {
    $user = User::factory()->create();

    $tokens = loginForRefreshTest($this, $user);

    $user->status = UserStatus::Suspended;
    $user->save();

    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $tokens['refresh_token'],
    ])->assertUnauthorized();

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('rejects refresh from stateful requests', function () {
    $user = User::factory()->create();

    $tokens = loginForRefreshTest($this, $user);

    $this->withHeader('Origin', 'http://localhost:3000')
        ->postJson('/api/auth/token/refresh', [
            'refresh_token' => $tokens['refresh_token'],
        ])
        ->assertForbidden();

    $this->assertDatabaseCount('refresh_tokens', 1);
});

it('rate limits refresh requests', function () {
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->postJson('/api/auth/token/refresh', [
            'refresh_token' => bin2hex(random_bytes(32)),
        ])->assertUnauthorized();
    }

    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => bin2hex(random_bytes(32)),
    ])->assertStatus(429);
});

it('revokes the family during access token logout', function () {
    $user = User::factory()->create();

    $tokens = loginForRefreshTest($this, $user);

    $this->withToken($tokens['access_token'])
        ->postJson('/api/auth/token/logout')
        ->assertNoContent();

    Auth::forgetGuards();

    $this->assertDatabaseCount('personal_access_tokens', 0);

    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $tokens['refresh_token'],
    ])->assertUnauthorized();
});

it('supports logout after the access token has expired', function () {
    $user = User::factory()->create();

    $tokens = loginForRefreshTest($this, $user);

    $this->travel(16)->minutes();

    $this->postJson('/api/auth/token/revoke', [
        'refresh_token' => $tokens['refresh_token'],
    ])->assertNoContent();

    $this->assertDatabaseCount('personal_access_tokens', 0);

    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $tokens['refresh_token'],
    ])->assertUnauthorized();
});

it('supports repeated refresh token revocation', function () {
    $user = User::factory()->create();

    $tokens = loginForRefreshTest($this, $user);

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->postJson('/api/auth/token/revoke', [
            'refresh_token' => $tokens['refresh_token'],
        ])->assertNoContent();
    }

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('preserves mobile tokens during web session logout', function () {
    $user = User::factory()->create();

    $tokens = loginForRefreshTest($this, $user);

    $this->actingAs($user, 'web')
        ->withHeader('Origin', 'http://localhost:3000')
        ->postJson('/api/auth/logout')
        ->assertNoContent();

    Auth::forgetGuards();

    $this->flushHeaders()
        ->postJson('/api/auth/token/refresh', [
            'refresh_token' => $tokens['refresh_token'],
        ])
        ->assertOk();
});

it('prevents multiple unconsumed tokens in one family', function () {
    $user = User::factory()->create();

    loginForRefreshTest($this, $user);

    $family = DB::table('refresh_token_families')->first();

    $accessToken = $user->createToken('Second Token');

    expect(fn () => DB::transaction(
        fn () => DB::table('refresh_tokens')->insert([
            'family_id' => $family->id,
            'token_hash' => hash('sha256', 'another-token'),
            'access_token_id' => $accessToken->accessToken->id,
            'created_at' => now(),
        ])
    ))->toThrow(QueryException::class);

    $this->assertDatabaseCount('refresh_tokens', 1);
});

it('prunes expired families and their refresh token history', function () {
    $user = User::factory()->create();

    loginForRefreshTest($this, $user);

    $this->travel(32)->days();

    $deleted = app(RefreshTokenService::class)
        ->pruneExpiredFamilies();

    expect($deleted)->toBe(1);

    $this->assertDatabaseCount('refresh_token_families', 0);
    $this->assertDatabaseCount('refresh_tokens', 0);
});

it('preserves unexpired refresh token families during cleanup', function () {
    $user = User::factory()->create();

    loginForRefreshTest($this, $user);

    $deleted = app(RefreshTokenService::class)
        ->pruneExpiredFamilies();

    expect($deleted)->toBe(0);

    $this->assertDatabaseCount('refresh_token_families', 1);
    $this->assertDatabaseCount('refresh_tokens', 1);
});

it('revokes only the current device family during logout', function () {
    $user = User::factory()->create();

    $phone = loginForRefreshTest($this, $user, 'Phone');
    $tablet = loginForRefreshTest($this, $user, 'Tablet');

    $this->withToken($phone['access_token'])
        ->postJson('/api/auth/token/logout')
        ->assertNoContent();

    Auth::forgetGuards();

    $this->flushHeaders();

    $phoneFamily = DB::table('refresh_token_families')
        ->where('user_id', $user->id)
        ->where('device_name', 'Phone')
        ->first();

    $tabletFamily = DB::table('refresh_token_families')
        ->where('user_id', $user->id)
        ->where('device_name', 'Tablet')
        ->first();

    expect($phoneFamily->revoked_at)->not->toBeNull();

    expect($tabletFamily->revoked_at)->toBeNull();

    $this->assertDatabaseCount('personal_access_tokens', 1);

    $this->withToken($phone['access_token'])
        ->getJson('/api/user')
        ->assertUnauthorized();

    Auth::forgetGuards();

    $this->flushHeaders()
        ->postJson('/api/auth/token/refresh', [
            'refresh_token' => $phone['refresh_token'],
        ])
        ->assertUnauthorized();

    Auth::forgetGuards();

    $this->withToken($tablet['access_token'])
        ->getJson('/api/user')
        ->assertOk();

    Auth::forgetGuards();

    $this->flushHeaders()
        ->postJson('/api/auth/token/refresh', [
            'refresh_token' => $tablet['refresh_token'],
        ])
        ->assertOk();
});

it('does not revoke unrelated families for an unknown refresh token', function () {
    $user = User::factory()->create();

    $tokens = loginForRefreshTest($this, $user);

    $this->postJson('/api/auth/token/revoke', [
        'refresh_token' => bin2hex(random_bytes(32)),
    ])->assertNoContent();

    $this->assertDatabaseCount('refresh_token_families', 1);

    $this->assertDatabaseCount('personal_access_tokens', 1);

    $family = DB::table('refresh_token_families')->first();

    expect($family->revoked_at)->toBeNull();

    $this->withToken($tokens['access_token'])
        ->getJson('/api/user')
        ->assertOk();
});

it('preserves other device families during refresh token revocation', function () {
    $user = User::factory()->create();

    $phone = loginForRefreshTest($this, $user, 'Phone');
    $tablet = loginForRefreshTest($this, $user, 'Tablet');

    $this->postJson('/api/auth/token/revoke', [
        'refresh_token' => $phone['refresh_token'],
    ])->assertNoContent();

    $phoneFamily = DB::table('refresh_token_families')
        ->where('user_id', $user->id)
        ->where('device_name', 'Phone')
        ->first();

    $tabletFamily = DB::table('refresh_token_families')
        ->where('user_id', $user->id)
        ->where('device_name', 'Tablet')
        ->first();

    expect($phoneFamily->revoked_at)->not->toBeNull();

    expect($tabletFamily->revoked_at)->toBeNull();

    $this->assertDatabaseCount('personal_access_tokens', 1);

    $this->postJson('/api/auth/token/refresh', [
        'refresh_token' => $phone['refresh_token'],
    ])->assertUnauthorized();

    $this->withToken($tablet['access_token'])
        ->getJson('/api/user')
        ->assertOk();

    Auth::forgetGuards();

    $this->flushHeaders()
        ->postJson('/api/auth/token/refresh', [
            'refresh_token' => $tablet['refresh_token'],
        ])
        ->assertOk();
});
