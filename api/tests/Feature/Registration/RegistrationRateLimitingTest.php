<?php

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;

uses(DatabaseMigrations::class);

beforeEach(function () {
    config([
        'otp.hmac_key' => str_repeat('ab', 32),
        'otp.sms.driver' => 'fake',
    ]);

    $this->freezeSecond();

    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.10',
    ]);
});

afterEach(function () {
    DB::table('otp_challenges')->delete();
});

it('limits OTP issuance requests per IP address', function () {
    for ($attempt = 0; $attempt < 20; $attempt++) {
        $this->postJson('/api/auth/register/otp', [
            'mobile' => 'invalid-mobile',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/auth/register/otp', [
        'mobile' => '+12025550123',
    ])->assertStatus(429)
        ->assertHeader('Retry-After');

    $this->assertDatabaseCount('otp_challenges', 0);
});

it('limits OTP verification requests per IP address', function () {
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $this->postJson('/api/auth/register', [])
            ->assertUnprocessable();
    }

    $this->postJson('/api/auth/register', [])
        ->assertStatus(429)
        ->assertHeader('Retry-After');

    $this->assertDatabaseCount('users', 0);
});

it('isolates OTP issuance limits between IP addresses', function () {
    config([
        'otp.rate_limits.send_per_ip_per_hour' => 2,
    ]);

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->postJson('/api/auth/register/otp', [
            'mobile' => 'invalid-mobile',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/auth/register/otp', [
        'mobile' => '+12025550123',
    ])->assertStatus(429);

    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.11',
    ])->postJson('/api/auth/register/otp', [
        'mobile' => '+12025550123',
    ])->assertOk();

    $this->assertDatabaseCount('otp_challenges', 1);
});

it('isolates OTP verification limits between IP addresses', function () {
    config([
        'otp.rate_limits.verify_per_ip_per_minute' => 2,
    ]);

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->postJson('/api/auth/register', [])
            ->assertUnprocessable();
    }

    $this->postJson('/api/auth/register', [])
        ->assertStatus(429);

    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.11',
    ])->postJson('/api/auth/register', [])
        ->assertUnprocessable();
});

it('allows OTP issuance requests after the IP limit expires', function () {
    config([
        'otp.rate_limits.send_per_ip_per_hour' => 2,
    ]);

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->postJson('/api/auth/register/otp', [
            'mobile' => 'invalid-mobile',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/auth/register/otp', [
        'mobile' => '+12025550123',
    ])->assertStatus(429);

    $this->travel(3601)->seconds();

    $this->postJson('/api/auth/register/otp', [
        'mobile' => '+12025550123',
    ])->assertOk();
});

it('allows OTP verification requests after the IP limit expires', function () {
    config([
        'otp.rate_limits.verify_per_ip_per_minute' => 2,
    ]);

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->postJson('/api/auth/register', [])
            ->assertUnprocessable();
    }

    $this->postJson('/api/auth/register', [])
        ->assertStatus(429);

    $this->travel(61)->seconds();

    $this->postJson('/api/auth/register', [])
        ->assertUnprocessable();
});

it('keeps OTP issuance and verification IP limits independent', function () {
    config([
        'otp.rate_limits.send_per_ip_per_hour' => 2,
    ]);

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->postJson('/api/auth/register/otp', [
            'mobile' => 'invalid-mobile',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/auth/register/otp', [
        'mobile' => '+12025550123',
    ])->assertStatus(429);

    $this->postJson('/api/auth/register', [])
        ->assertUnprocessable();
});

it('enforces destination cooldown across different IP addresses', function () {
    $this->postJson('/api/auth/register/otp', [
        'mobile' => '+12025550123',
    ])->assertOk();

    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.11',
    ])->postJson('/api/auth/register/otp', [
        'mobile' => '+12025550123',
    ])->assertStatus(429);

    $this->assertDatabaseCount('otp_challenges', 1);
});

it('shares OTP issuance IP limits between registration and login', function () {
    config([
        'otp.rate_limits.send_per_ip_per_hour' => 2,
    ]);

    $this->postJson('/api/auth/register/otp', [
        'mobile' => 'invalid-mobile',
    ])->assertUnprocessable();

    $this->postJson('/api/auth/login/otp', [
        'mobile' => 'invalid-mobile',
    ])->assertUnprocessable();

    $this->postJson('/api/auth/login/otp', [
        'mobile' => '+12025550123',
    ])->assertStatus(429)
        ->assertHeader('Retry-After');
});

it('shares OTP verification limits across registration and both login channels', function () {
    config([
        'otp.rate_limits.verify_per_ip_per_minute' => 3,
        'sanctum.stateful' => ['localhost:3000'],
    ]);

    $this->postJson('/api/auth/register', [])
        ->assertUnprocessable();

    $this->postJson('/api/auth/token/login/otp', [])
        ->assertUnprocessable();

    $this->withHeader(
        'Origin',
        'http://localhost:3000',
    )->postJson('/api/auth/login/otp/verify', [])
        ->assertUnprocessable();

    $this->postJson('/api/auth/login/otp/verify', [])
        ->assertStatus(429)
        ->assertHeader('Retry-After');
});

it('does not bypass OTP rate limits using untrusted forwarded IP headers', function () {
    config([
        'otp.rate_limits.send_per_ip_per_hour' => 2,
    ]);

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->withHeader(
            'X-Forwarded-For',
            '198.51.100.'.($attempt + 1),
        )->postJson('/api/auth/register/otp', [
            'mobile' => 'invalid-mobile',
        ])->assertUnprocessable();
    }

    $this->withHeader(
        'X-Forwarded-For',
        '198.51.100.100',
    )->postJson('/api/auth/register/otp', [
        'mobile' => '+12025550123',
    ])->assertStatus(429);
});
