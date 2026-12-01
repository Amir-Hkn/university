<?php

use App\Authentication\Otp\Services\OtpIpRateLimiter;
use App\Authentication\Otp\Services\OtpSecretVerifier;
use App\Enums\OtpPurpose;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

uses(DatabaseMigrations::class);

beforeEach(function () {
    config([
        'otp.hmac_key' => str_repeat('ab', 32),

        'otp.sms.driver' => 'fake',

        'app.key' => 'base64:'.base64_encode(
                str_repeat('x', 32),
            ),

        'sanctum.expiration' => 15,

        'mobile_auth.refresh_lifetime_days' => 30,
    ]);
});

afterEach(function () {
    DB::table('refresh_tokens')->delete();

    DB::table('refresh_token_families')->delete();

    DB::table('personal_access_tokens')->delete();

    DB::table('otp_challenges')->delete();

    DB::table('otp_ip_limits')->delete();

    DB::table('users')->delete();
});

it('preserves OTP security invariants under concurrent workflows', function (
    string $scenario,
) {
    $destination = '+12025550123';

    $ip = '192.0.2.10';

    $code = '004218';

    $contextId = (string) Str::uuid();

    $isRateLimitTest = str_starts_with(
        $scenario,
        'rate-',
    );

    $limit = $scenario === 'rate-new'
        ? 1
        : 2;

    config([
        'otp.rate_limits.send_per_ip_per_hour' => $limit,
    ]);

    if ($isRateLimitTest) {
        if ($scenario === 'rate-existing') {
            expect(
                app(OtpIpRateLimiter::class)
                    ->admit('send', $ip),
            )->toBe(0);
        }
    } else {
        $user = User::factory()->create([
            'mobile' => $destination,

            'mobile_verified_at' => now(),
        ]);

        $issuedAt = now()
            ->toImmutable()
            ->startOfSecond()
            ->subSeconds(61);

        DB::table('otp_challenges')->insert([
            'user_id' => $user->id,

            'destination' => $destination,

            'purpose' => 'login',

            'context_id' => $contextId,

            'secret_verifier' => app(
                OtpSecretVerifier::class,
            )->make(
                $contextId,
                $destination,
                OtpPurpose::Login,
                $code,
            ),

            'attempts' => 0,

            'issued_at' => $issuedAt,

            'expires_at' => $issuedAt
                ->addSeconds(120),

            'created_at' => $issuedAt,

            'updated_at' => $issuedAt,
        ]);
    }

    $worker = <<<'PHP'
        require 'vendor/autoload.php';

        $app = require 'bootstrap/app.php';

        $app->make(
            Illuminate\Contracts\Console\Kernel::class
        )->bootstrap();

        $db = Illuminate\Support\Facades\DB::class;

        $identity = $db::selectOne(
            'SELECT current_database() AS database_name,
                    current_user AS username'
        );

        if (
            ! $app->environment('testing') ||
            $app->configurationIsCached() ||
            $identity->database_name !== 'university_test' ||
            $identity->username !== 'university_test'
        ) {
            exit(2);
        }

        config([
            'otp.hmac_key' => str_repeat('ab', 32),
            'otp.sms.driver' => 'fake',
            'otp.max_attempts' => 5,

            'app.key' => 'base64:'.base64_encode(
                str_repeat('x', 32)
            ),

            'sanctum.expiration' => 15,
            'mobile_auth.refresh_lifetime_days' => 30,

            'otp.rate_limits.send_per_ip_per_hour'
                => (int) $argv[5],
        ]);

        $db::selectOne(
            "select set_config('application_name', ?, false)",
            [$argv[1]]
        );

        $action = $argv[2];

        if ($action === 'login') {
            $result = $app->make(
                App\Authentication\Services\OtpAuthenticationService::class
            )->authenticateForDevice(
                contextId: $argv[3],
                mobile: $argv[4],
                code: stream_get_contents(STDIN),
                deviceName: $argv[1]
            );

            echo $result === null
                ? 'rejected'
                : 'authenticated';

        } elseif ($action === 'resend') {
            $app->make(
                App\Authentication\Otp\Services\OtpChallengeService::class
            )->issueLogin($argv[4]);

            echo 'issued';

        } elseif ($action === 'rate') {
            $retryAfter = $app->make(
                App\Authentication\Otp\Services\OtpIpRateLimiter::class
            )->admit('send', $argv[4]);

            echo $retryAfter === 0
                ? 'admitted'
                : 'limited';

        } else {
            exit(3);
        }
        PHP;

    $connection = DB::connection()->getConfig();

    $environment = [
        'APP_ENV' => 'testing',

        'DB_CONNECTION' => 'pgsql',

        'DB_HOST' => (string) $connection['host'],

        'DB_PORT' => (string) $connection['port'],

        'DB_DATABASE' => 'university_test',

        'DB_USERNAME' => (string) $connection['username'],

        'DB_PASSWORD' => (string) $connection['password'],

        'DB_URL' => false,
    ];

    $workers = [];

    try {
        DB::beginTransaction();

        if ($scenario === 'rate-new') {
            DB::statement(
                'LOCK TABLE otp_ip_limits IN SHARE MODE',
            );
        } elseif ($scenario === 'rate-existing') {
            DB::table('otp_ip_limits')
                ->lockForUpdate()
                ->sole();
        } else {
            DB::table('otp_challenges')
                ->where('context_id', $contextId)
                ->lockForUpdate()
                ->sole();
        }

        $actions = match ($scenario) {
            'login-login' => ['login', 'login'],

            'resend-login' => ['resend', 'login'],

            'rate-existing',
            'rate-new' => ['rate', 'rate'],
        };

        $workerNames = [
            'otp-security-worker-a',

            'otp-security-worker-b',
        ];

        foreach ($actions as $index => $action) {
            $process = new Process(
                [
                    PHP_BINARY,
                    '-r',
                    $worker,
                    $workerNames[$index],
                    $action,
                    $contextId,
                    $isRateLimitTest ? $ip : $destination,
                    (string) $limit,
                ],
                base_path(),
                $environment,
                $action === 'login' ? $code : '',
                40,
            );

            $workers[] = $process;

            $process->start();
        }

        $deadline = microtime(true) + 15;

        $waiting = 0;

        do {
            DB::selectOne(
                'select pg_stat_clear_snapshot()',
            );

            $waiting = (int) DB::selectOne(
                "SELECT COUNT(*) AS total
                 FROM pg_stat_activity
                 WHERE application_name IN (?, ?)
                 AND datname = current_database()
                 AND wait_event_type = 'Lock'",
                $workerNames,
            )->total;

            if ($waiting === 2) {
                break;
            }

            usleep(50_000);
        } while (microtime(true) < $deadline);

        expect($waiting)->toBe(2);

        DB::commit();

        $results = [];

        foreach ($workers as $process) {
            $process->wait();

            expect($process->isSuccessful())
                ->toBeTrue();

            $results[] = trim(
                $process->getOutput(),
            );
        }

        sort($results);

        if ($isRateLimitTest) {
            expect($results)->toBe([
                'admitted',
                'limited',
            ]);

            $counter = DB::table('otp_ip_limits')
                ->sole();

            expect((int) $counter->hits)
                ->toBe($limit);

            return;
        }

        $previous = DB::table('otp_challenges')
            ->where('context_id', $contextId)
            ->sole();

        expect($previous->secret_verifier)
            ->toBeNull();

        if ($scenario === 'login-login') {
            expect($results)->toBe([
                'authenticated',
                'rejected',
            ]);

            expect($previous->consumed_at)
                ->not->toBeNull()
                ->and($previous->invalidated_at)
                ->toBeNull();

            $this->assertDatabaseCount(
                'otp_challenges',
                1,
            );
        } else {
            expect($results)->toContain('issued');

            $this->assertDatabaseCount(
                'otp_challenges',
                2,
            );

            $newChallenge = DB::table('otp_challenges')
                ->where('context_id', '<>', $contextId)
                ->sole();

            expect($newChallenge->consumed_at)
                ->toBeNull()
                ->and($newChallenge->invalidated_at)
                ->toBeNull()
                ->and($newChallenge->secret_verifier)
                ->not->toBeNull();

            if (in_array(
                'authenticated',
                $results,
                true,
            )) {
                expect($previous->consumed_at)
                    ->not->toBeNull()
                    ->and($previous->invalidated_at)
                    ->toBeNull();
            } else {
                expect($results)->toContain('rejected');

                expect($previous->consumed_at)
                    ->toBeNull()
                    ->and($previous->invalidated_at)
                    ->not->toBeNull();
            }
        }

        $expectedTokens = in_array(
            'authenticated',
            $results,
            true,
        ) ? 1 : 0;

        $this->assertDatabaseCount(
            'personal_access_tokens',
            $expectedTokens,
        );

        $this->assertDatabaseCount(
            'refresh_token_families',
            $expectedTokens,
        );

        $this->assertDatabaseCount(
            'refresh_tokens',
            $expectedTokens,
        );

    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        foreach ($workers as $process) {
            if ($process->isRunning()) {
                $process->stop();
            }
        }
    }
})->with([
    'concurrent token login' => ['login-login'],

    'resend versus login verification' => ['resend-login'],

    'concurrent existing IP counter' => ['rate-existing'],

    'concurrent first IP counter' => ['rate-new'],
]);
