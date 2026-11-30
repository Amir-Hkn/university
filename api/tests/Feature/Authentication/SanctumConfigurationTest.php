<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('issues csrf and session cookies', function () {
    $this->withHeader('Origin', 'http://localhost:3000')
        ->get('/sanctum/csrf-cookie')
        ->assertNoContent()
        ->assertCookie('XSRF-TOKEN')
        ->assertCookie(config('session.cookie'));
});

it('allows credentialed cors requests from the frontend', function () {
    config([
        'cors.allowed_origins' => ['http://localhost:3000'],
    ]);

    $this->call('OPTIONS', '/api/user', [], [], [], [
        'HTTP_ORIGIN' => 'http://localhost:3000',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ])
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000')
        ->assertHeader('Access-Control-Allow-Credentials', 'true');
});

it('rejects cors origins outside the allowlist', function () {
    config([
        'cors.allowed_origins' => ['http://localhost:3000'],
    ]);

    $untrustedOrigin = 'https://untrusted.example';

    $response = $this->call('OPTIONS', '/api/user', [], [], [], [
        'HTTP_ORIGIN' => $untrustedOrigin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ]);

    $response->assertNoContent();
    $allowedOrigin = $response->headers->get('Access-Control-Allow-Origin');

    expect($allowedOrigin)->not->toBe($untrustedOrigin)->not->toBe('*');
    expect($allowedOrigin === null || $allowedOrigin === 'http://localhost:3000')->toBeTrue();
});

it('rejects expired personal access tokens', function () {
    config(['sanctum.expiration' => 15]);

    $user = User::factory()->create();

    $issuedToken = $user->createToken('android-phone');

    $this->travel(16)->minutes();

    $this->withToken($issuedToken->plainTextToken)->getJson('/api/user')->assertUnauthorized();
});
