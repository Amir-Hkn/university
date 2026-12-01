<?php

it('loads the configured OTP security policy', function () {
    expect(config('otp.length'))
        ->toBe(6)
        ->and(config('otp.expiration_seconds'))
        ->toBe(120)
        ->and(config('otp.resend_cooldown_seconds'))
        ->toBe(60)
        ->and(config('otp.max_attempts'))
        ->toBe(5);
});

it('loads the configured OTP rate limits', function () {
    expect(config('otp.rate_limits.send_per_destination_per_hour'))
        ->toBe(5)
        ->and(config('otp.rate_limits.send_per_ip_per_hour'))
        ->toBe(20)
        ->and(config('otp.rate_limits.verify_per_ip_per_minute'))
        ->toBe(30);
});
