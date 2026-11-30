<?php

use App\Authentication\Services\RefreshTokenService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

uses(DatabaseMigrations::class);

it('serializes concurrent refresh attempts for one token family', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql');

    expect(DB::connection()->getDatabaseName())
        ->toBe('university_test');

    $user = User::factory()->create();

    $tokens = app(RefreshTokenService::class)
        ->start($user, 'Concurrency Test Device');

    $familyId = DB::table('refresh_token_families')
        ->value('id');

    $worker = <<<'PHP'
        require 'vendor/autoload.php';

        $app = require 'bootstrap/app.php';

        $app->make(
            Illuminate\Contracts\Console\Kernel::class
        )->bootstrap();

        $db = Illuminate\Support\Facades\DB::class;

        if (
            ! $app->environment('testing') ||
            $db::selectOne('select current_database() as name')->name
                !== 'university_test'
        ) {
            exit(2);
        }

        $db::selectOne(
            "select set_config('application_name', ?, false)",
            [$argv[1]]
        );

        $token = stream_get_contents(STDIN);

        $result = $app->make(
            App\Authentication\Services\RefreshTokenService::class
        )->rotate($token);

        echo $result === null ? '401' : '200';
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

        DB::table('refresh_token_families')
            ->where('id', $familyId)
            ->lockForUpdate()
            ->first();

        foreach (['refresh-worker-a', 'refresh-worker-b'] as $name) {
            $process = new Process(
                [PHP_BINARY, '-r', $worker, $name],
                base_path(),
                $environment,
                $tokens['refresh_token'],
                40,
            );

            $workers[] = $process;

            $process->start();
        }

        $deadline = microtime(true) + 15;

        $waiting = 0;

        do {
            DB::selectOne('select pg_stat_clear_snapshot()');

            $waiting = (int) DB::selectOne(
                "SELECT COUNT(*) AS total
                 FROM pg_stat_activity
                 WHERE application_name IN (?, ?)
                 AND wait_event_type = 'Lock'",
                ['refresh-worker-a', 'refresh-worker-b']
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

            expect($process->isSuccessful())->toBeTrue();

            $results[] = trim($process->getOutput());
        }

        sort($results);

        expect($results)->toBe(['200', '401']);

        $this->assertDatabaseCount('refresh_tokens', 2);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $family = DB::table('refresh_token_families')
            ->where('id', $familyId)
            ->first();

        expect($family->revoked_at)->not->toBeNull();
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
});
