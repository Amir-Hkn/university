<?php

return [
    'length' => 6,

    'expiration_seconds' => 120,

    'resend_cooldown_seconds' => 60,

    'max_attempts' => 5,

    'hmac_key' => env('OTP_HMAC_KEY'),

    'sms' => [
        'driver' => env('OTP_SMS_DRIVER', 'disabled'),
    ],

    'rate_limits' => [
        'send_per_destination_per_hour' => 5,

        'send_per_ip_per_hour' => 20,

        'verify_per_ip_per_minute' => 30,
    ],
];
