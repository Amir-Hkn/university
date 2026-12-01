<?php

use App\Authentication\Otp\Services\OtpSecretVerifier;
use App\Enums\OtpPurpose;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

uses(DatabaseMigrations::class);

it('serializes concurrent OTP verification requests', function (
    bool $correctCode,
) {
    expect(DB::connection()->getDriverName())
        ->toBe('pgsql');

    expect(DB::connection()->getDatabaseName())
        ->toBe('university_test');

    config([
        'otp.hmac_key' => str_repeat('ab', 32),
        'otp.max_attempts' => 5,
    ]);

    $destination = '+12025550123';

    $contextId = (string) Str::uuid();

    $code = '004218';

    $submittedCode = $correctCode
        ? $code
        : '999999';

    $issuedAt = now()->startOfSecond();

    $challengeId = DB::table('otp_challenges')
        ->insertGetId([
            'user_id' => null,

            'destination' => $destination,

            'purpose' => OtpPurpose::Registration->value,

            'context_id' => $contextId,

            'secret_verifier' => app(
                OtpSecretVerifier::class,
            )->make(
                $contextId,
                $destination,
                OtpPurpose::Registration,
                $code,
            ),

            'attempts' => 0,

            'issued_at' => $issuedAt,

            'expires_at' => $issuedAt->copy()
                ->addSeconds(120),

            'created_at' => $issuedAt,

            'updated_at' => $issuedAt,
        ]);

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
            $identity->database_name !== 'university_test' ||
            $identity->username !== 'university_test'
        ) {
            exit(2);
        }

        config([
            'otp.hmac_key' => str_repeat('ab', 32),
            'otp.max_attempts' => 5,
        ]);

        $db::selectOne(
            "select set_config('application_name', ?, false)",
            [$argv[1]]
        );

        $service = $app->make(
            App\Authentication\Otp\Services\OtpVerificationService::class
        );

        $code = stream_get_contents(STDIN);

        $result = $db::transaction(
            function () use ($db, $service, $argv, $code) {
                $db::statement(
                    'SET TRANSACTION ISOLATION LEVEL READ COMMITTED'
                );

                return $service->consume(
                    contextId: $argv[2],
                    mobile: $argv[3],
                    purpose: App\Enums\OtpPurpose::Registration,
                    code: $code
                );
            }
        );

        echo $result ? 'accepted' : 'rejected';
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

        DB::table('otp_challenges')
            ->where('id', $challengeId)
            ->lockForUpdate()
            ->first();

        foreach ([
                     'otp-verification-worker-a',
                     'otp-verification-worker-b',
                 ] as $name) {
            $process = new Process(
                [
                    PHP_BINARY,
                    '-r',
                    $worker,
                    $name,
                    $contextId,
                    $destination,
                ],
                base_path(),
                $environment,
                $submittedCode,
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
                 AND wait_event_type = 'Lock'",
                [
                    'otp-verification-worker-a',
                    'otp-verification-worker-b',
                ],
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

        $challenge = DB::table('otp_challenges')
            ->where('id', $challengeId)
            ->first();

        if ($correctCode) {
            expect($results)->toBe([
                'accepted',
                'rejected',
            ]);

            expect($challenge->consumed_at)
                ->not->toBeNull()
                ->and($challenge->secret_verifier)
                ->toBeNull()
                ->and((int) $challenge->attempts)
                ->toBe(0);
        } else {
            expect($results)->toBe([
                'rejected',
                'rejected',
            ]);

            expect((int) $challenge->attempts)
                ->toBe(2)
                ->and($challenge->consumed_at)
                ->toBeNull()
                ->and($challenge->invalidated_at)
                ->toBeNull()
                ->and($challenge->secret_verifier)
                ->not->toBeNull();
        }

        $this->assertDatabaseCount(
            'otp_challenges',
            1,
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

        DB::table('otp_challenges')->delete();
    }
})->with([
    'concurrent correct OTP submissions' => [true],

    'concurrent incorrect OTP submissions' => [false],
]);
