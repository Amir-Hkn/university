<?php

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

uses(DatabaseMigrations::class);

it('serializes concurrent issuance for a destination with no existing challenge', function () {
    expect(DB::connection()->getDriverName())
        ->toBe('pgsql');

    expect(DB::connection()->getDatabaseName())
        ->toBe('university_test');

    $destination = '+12025550123';

    $worker = <<<'PHP'
        require 'vendor/autoload.php';

        $app = require 'bootstrap/app.php';

        $app->make(
            Illuminate\Contracts\Console\Kernel::class
        )->bootstrap();

        $db = Illuminate\Support\Facades\DB::class;

        if (
            ! $app->environment('testing') ||
            $db::selectOne(
                'select current_database() as name'
            )->name !== 'university_test'
        ) {
            exit(2);
        }

        config([
            'otp.hmac_key' => str_repeat('ab', 32),
            'otp.sms.driver' => 'fake',
        ]);

        $db::selectOne(
            "select set_config('application_name', ?, false)",
            [$argv[1]]
        );

        $service = $app->make(
            App\Authentication\Otp\Services\OtpChallengeService::class
        );

        try {
            $service->issue(
                $argv[2],
                App\Enums\OtpPurpose::Registration
            );

            echo 'issued';
        } catch (
            App\Authentication\Otp\Exceptions\OtpIssuanceThrottledException
        ) {
            echo 'throttled';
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
        $this->assertDatabaseCount(
            'otp_challenges',
            0,
        );

        DB::beginTransaction();

        DB::selectOne(
            'SELECT pg_advisory_xact_lock(
                hashtextextended(CAST(? AS text), 0)
            )',
            ['university:otp:issue:'.$destination],
        );

        foreach ([
                     'otp-worker-a',
                     'otp-worker-b',
                 ] as $name) {
            $process = new Process(
                [
                    PHP_BINARY,
                    '-r',
                    $worker,
                    $name,
                    $destination,
                ],
                base_path(),
                $environment,
                null,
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
                 AND wait_event_type = 'Lock'
                 AND wait_event = 'advisory'",
                [
                    'otp-worker-a',
                    'otp-worker-b',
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

        expect($results)->toBe([
            'issued',
            'throttled',
        ]);

        $this->assertDatabaseCount(
            'otp_challenges',
            1,
        );

        $challenge = DB::table('otp_challenges')
            ->sole();

        expect($challenge->destination)
            ->toBe($destination)
            ->and($challenge->invalidated_at)
            ->toBeNull()
            ->and($challenge->consumed_at)
            ->toBeNull();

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
});
