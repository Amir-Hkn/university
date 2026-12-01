<?php

use App\Authentication\Otp\Services\OtpIpRateLimiter;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;

uses(DatabaseMigrations::class);

beforeEach(function () {
    config([
        'app.key' => 'base64:'.base64_encode(
                str_repeat('x', 32),
            ),

        'otp.rate_limits.send_per_ip_per_hour' => 2,

        'otp.rate_limits.verify_per_ip_per_minute' => 2,
    ]);

    $this->freezeSecond();

    $this->limiter = app(OtpIpRateLimiter::class);
});

it('does not increment counters beyond the configured limit', function () {
    $ip = '192.0.2.10';

    expect($this->limiter->admit('send', $ip))
        ->toBe(0);

    expect($this->limiter->admit('send', $ip))
        ->toBe(0);

    expect($this->limiter->admit('send', $ip))
        ->toBe(3600);

    $counter = DB::table('otp_ip_limits')->sole();

    expect((int) $counter->hits)
        ->toBe(2);

    expect($counter->ip_hash)
        ->toMatch('/\A[a-f0-9]{64}\z/');
});

it('resets the counter at the expiration boundary', function () {
    $ip = '192.0.2.10';

    $this->limiter->admit('send', $ip);

    $this->limiter->admit('send', $ip);

    $this->travel(3599)->seconds();

    expect($this->limiter->admit('send', $ip))
        ->toBe(1);

    $this->travel(1)->seconds();

    expect($this->limiter->admit('send', $ip))
        ->toBe(0);

    expect(
        (int) DB::table('otp_ip_limits')->sole()->hits,
    )->toBe(1);
});

it('normalizes equivalent IPv6 addresses into the same bucket', function () {
    expect(
        $this->limiter->admit('send', '2001:db8::1'),
    )->toBe(0);

    expect(
        $this->limiter->admit(
            'send',
            '2001:0db8:0000:0000:0000:0000:0000:0001',
        ),
    )->toBe(0);

    expect(
        $this->limiter->admit('send', '2001:db8::1'),
    )->toBeGreaterThan(0);

    $this->assertDatabaseCount(
        'otp_ip_limits',
        1,
    );
});

it('rejects invalid rate limit configuration', function () {
    config([
        'otp.rate_limits.send_per_ip_per_hour' => 0,
    ]);

    expect(
        fn () => $this->limiter->admit(
            'send',
            '192.0.2.10',
        ),
    )->toThrow(LogicException::class);

    $this->assertDatabaseCount(
        'otp_ip_limits',
        0,
    );
});

it('rejects unsupported rate limit buckets', function () {
    expect(
        fn () => $this->limiter->admit(
            'unknown',
            '192.0.2.10',
        ),
    )->toThrow(InvalidArgumentException::class);
});

it('requires an independent transaction boundary', function () {
    expect(
        fn () => DB::transaction(
            fn () => $this->limiter->admit(
                'send',
                '192.0.2.10',
            ),
        ),
    )->toThrow(LogicException::class);
});
