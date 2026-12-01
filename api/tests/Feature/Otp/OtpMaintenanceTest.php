<?php

use App\Authentication\Otp\Services\OtpMaintenanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->freezeSecond();

    $this->maintenance = app(
        OtpMaintenanceService::class,
    );
});

it('removes expired verifiers without modifying active or terminal challenges', function () {
    $now = now()->toImmutable();

    $createChallenge = function (array $attributes) use ($now): int {
        return DB::table('otp_challenges')
            ->insertGetId(array_merge([
                'destination' => '+12025550123',

                'purpose' => 'registration',

                'context_id' => (string) Str::uuid(),

                'secret_verifier' => str_repeat('a', 64),

                'attempts' => 0,

                'issued_at' => $now->subMinutes(2),

                'expires_at' => $now,

                'created_at' => $now->subMinutes(2),

                'updated_at' => $now->subMinutes(2),
            ], $attributes));
    };

    $expiredId = $createChallenge([]);

    $activeId = $createChallenge([
        'issued_at' => $now->subMinute(),

        'expires_at' => $now->addMinute(),
    ]);

    $consumedId = $createChallenge([
        'consumed_at' => $now->subMinute(),

        'secret_verifier' => null,
    ]);

    $invalidatedId = $createChallenge([
        'invalidated_at' => $now->subMinute(),

        'secret_verifier' => null,
    ]);

    $consumedBefore = DB::table('otp_challenges')
        ->find($consumedId);

    $invalidatedBefore = DB::table('otp_challenges')
        ->find($invalidatedId);

    expect(
        $this->maintenance->invalidateExpiredChallenges(),
    )->toBe(1);

    $expired = DB::table('otp_challenges')
        ->find($expiredId);

    expect($expired->invalidated_at)
        ->not->toBeNull()
        ->and($expired->secret_verifier)
        ->toBeNull()
        ->and($expired->consumed_at)
        ->toBeNull();

    $active = DB::table('otp_challenges')
        ->find($activeId);

    expect($active->invalidated_at)
        ->toBeNull()
        ->and($active->secret_verifier)
        ->not->toBeNull();

    expect(
        (array) DB::table('otp_challenges')->find($consumedId),
    )->toBe((array) $consumedBefore);

    expect(
        (array) DB::table('otp_challenges')->find($invalidatedId),
    )->toBe((array) $invalidatedBefore);

    $this->assertDatabaseCount(
        'otp_challenges',
        4,
    );

    expect(
        $this->maintenance->invalidateExpiredChallenges(),
    )->toBe(0);
});

it('deletes only expired IP rate limit counters', function () {
    DB::table('otp_ip_limits')->insert([
        [
            'bucket' => 'send',

            'ip_hash' => str_repeat('a', 64),

            'hits' => 20,

            'expires_at' => now()->timestamp,
        ],

        [
            'bucket' => 'verify',

            'ip_hash' => str_repeat('b', 64),

            'hits' => 10,

            'expires_at' => now()->addMinute()->timestamp,
        ],
    ]);

    expect(
        $this->maintenance->deleteExpiredIpLimits(),
    )->toBe(1);

    $this->assertDatabaseMissing('otp_ip_limits', [
        'ip_hash' => str_repeat('a', 64),
    ]);

    $this->assertDatabaseHas('otp_ip_limits', [
        'ip_hash' => str_repeat('b', 64),
        'hits' => 10,
    ]);

    expect(
        $this->maintenance->deleteExpiredIpLimits(),
    )->toBe(0);
});
