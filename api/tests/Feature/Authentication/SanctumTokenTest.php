<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates a personal access token and stores only its hash', function () {
    $user = User::factory()->create();

    $issuedToken = $user->createToken(
        'android-phone',
        ['profile:read'],
    );

    $plainTextToken = $issuedToken->plainTextToken;

    [$tokenId, $plainTextSecret] = explode('|', $plainTextToken, 2);

    expect($tokenId)->toBe(
        (string) $issuedToken->accessToken->getKey()
    );

    $this->assertDatabaseHas('personal_access_tokens', [
        'id' => $issuedToken->accessToken->getKey(),
        'tokenable_type' => $user->getMorphClass(),
        'tokenable_id' => $user->getKey(),
        'name' => 'android-phone',
        'token' => hash('sha256', $plainTextSecret),
    ]);
});

it('supports token abilities', function () {
    $user = User::factory()->create();

    $issuedToken = $user->createToken(
        'android-phone',
        ['profile:read'],
    );

    expect($issuedToken->accessToken->can('profile:read'))
        ->toBeTrue();

    expect($issuedToken->accessToken->can('profile:write'))
        ->toBeFalse();
});

it('can revoke a personal access token', function () {
    $user = User::factory()->create();

    $issuedToken = $user->createToken('android-phone');

    $tokenId = $issuedToken->accessToken->getKey();

    $issuedToken->accessToken->delete();

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $tokenId,
    ]);
});

it('authenticates an api request using a bearer token', function () {
    $user = User::factory()->create();

    $issuedToken = $user->createToken('android-phone');

    $this->withToken($issuedToken->plainTextToken)
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('id', $user->getKey());
});

it('rejects requests with an invalid bearer token', function () {
    $this->withToken('invalid-token')
        ->getJson('/api/user')
        ->assertUnauthorized();
});
