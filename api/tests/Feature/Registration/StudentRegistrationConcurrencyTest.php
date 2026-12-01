<?php

use App\Authentication\Otp\Services\OtpSecretVerifier;
use App\Enums\OtpPurpose;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

uses(DatabaseMigrations::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    config([
        'otp.hmac_key' => str_repeat('ab', 32),
        'otp.max_attempts' => 5,
    ]);
});

afterEach(function () {
    DB::table('otp_challenges')->delete();

    DB::table('users')->delete();
});

it('prevents duplicate student registration under concurrency', function (
    bool $sameContext,
) {
    expect(DB::connection()->getDriverName())
        ->toBe('pgsql');

    expect(DB::connection()->getDatabaseName())
        ->toBe('university_test');

    $destination = '+12025550123';

    $code = '004218';

    $issuedAt = now()->startOfSecond();

    $verifier = app(OtpSecretVerifier::class);

    $firstContext = (string) Str::uuid();

    $secondContext = $sameContext
        ? $firstContext
        : (string) Str::uuid();

    foreach (array_unique([
        $firstContext,
        $secondContext,
    ]) as $contextId) {
        DB::table('otp_challenges')->insert([
            'user_id' => null,

            'destination' => $destination,

            'purpose' => OtpPurpose::Registration->value,

            'context_id' => $contextId,

            'secret_verifier' => $verifier->make(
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
            App\Registration\Services\StudentRegistrationService::class
        );

        $code = stream_get_contents(STDIN);

        $user = $service->register(
            contextId: $argv[2],
            mobile: $argv[3],
            code: $code
        );

        echo $user === null ? 'rejected' : 'created';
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

        if ($sameContext) {
            DB::table('otp_challenges')
                ->where('context_id', $firstContext)
                ->lockForUpdate()
                ->first();
        } else {
            DB::statement(
                'LOCK TABLE users IN SHARE MODE',
            );
        }

        $requests = [
            [
                'registration-worker-a',
                $firstContext,
            ],
            [
                'registration-worker-b',
                $secondContext,
            ],
        ];

        foreach ($requests as [$name, $contextId]) {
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
                $code,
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
                    'registration-worker-a',
                    'registration-worker-b',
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
            'created',
            'rejected',
        ]);

        $this->assertDatabaseCount(
            'users',
            1,
        );

        $user = DB::table('users')
            ->where('mobile', $destination)
            ->sole();

        $role = DB::table('roles')
            ->where('id', $user->role_id)
            ->sole();

        expect($role->code)
            ->toBe('student');

        expect($user->mobile_verified_at)
            ->not->toBeNull();

        $expectedChallengeCount = $sameContext
            ? 1
            : 2;

        $this->assertDatabaseCount(
            'otp_challenges',
            $expectedChallengeCount,
        );

        expect(
            DB::table('otp_challenges')
                ->whereNotNull('consumed_at')
                ->whereNull('secret_verifier')
                ->count(),
        )->toBe($expectedChallengeCount);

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
    'concurrent registration using the same OTP' => [
        true,
    ],

    'concurrent registration using different OTP contexts' => [
        false,
    ],
]);
