<?php

use App\Authentication\Data\LoginCredentials;

it('creates credentials using an email address', function () {
    $credentials = LoginCredentials::from(
        'student@example.com',
        'secret-password',
    );

    expect($credentials->identifier)
        ->toBe('student@example.com')
        ->and($credentials->field)
        ->toBe('email')
        ->and($credentials->password())
        ->toBe('secret-password');
});

it('normalizes email addresses', function () {
    $credentials = LoginCredentials::from(
        '  STUDENT@EXAMPLE.COM  ',
        'secret-password',
    );

    expect($credentials->identifier)->toBe('student@example.com');
});

it('creates credentials using a mobile number', function () {
    $credentials = LoginCredentials::from(
        '+989121234567',
        'secret-password',
    );

    expect($credentials->identifier)
        ->toBe('+989121234567')
        ->and($credentials->field)
        ->toBe('mobile');
});

it('trims surrounding spaces from mobile numbers', function () {
    $credentials = LoginCredentials::from(
        '  +989121234567  ',
        'secret-password',
    );

    expect($credentials->identifier)
        ->toBe('+989121234567');
});

it('rejects invalid identifiers', function (string $identifier) {
    expect(
        fn () => LoginCredentials::from(
            $identifier,
            'secret-password',
        )
    )->toThrow(InvalidArgumentException::class);
})->with([
    '',
    'invalid-email',
    'student@',
    '09121234567',
    '00989121234567',
    '+0123456789',
    '+1234567890123456',
]);

it('rejects an empty password', function () {
    expect(
        fn () => LoginCredentials::from(
            'student@example.com',
            '',
        )
    )->toThrow(InvalidArgumentException::class);
});

it('preserves the original password', function () {
    $credentials = LoginCredentials::from(
        'student@example.com',
        '  secret-password  ',
    );

    expect($credentials->password())
        ->toBe('  secret-password  ');
});
