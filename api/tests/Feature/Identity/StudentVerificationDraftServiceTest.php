<?php

use App\Enums\IdentityVerificationStatus as Status;
use App\Enums\UserStatus;
use App\Exceptions\Identity\VerificationDraftConflict;
use App\IdentityVerification\Services\StudentVerificationDraftService;
use App\Models\AcademicProgram;
use App\Models\IdentityVerificationCase;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->service = app(StudentVerificationDraftService::class);

    $this->student = User::factory()->create();

    $this->program = AcademicProgram::create([
        'code' => 'TEST-DRAFT-CE',
        'name' => 'Computer Engineering',
        'degree_level' => 'bachelor',
    ]);

    $this->makeCase = function (
        User $student,
        Status $status,
    ): IdentityVerificationCase {
        $case = new IdentityVerificationCase;

        $case->user_id = $student->id;
        $case->status = $status;
        $case->requested_program_id = $this->program->id;
        $case->national_id_ciphertext = '0000000019';
        $case->birth_date = '2000-01-01';
        $case->submitted_mobile = $student->mobile;

        if ($status !== Status::Draft) {
            $case->submitted_at = now()->subHour();
        }

        if ($status->isTerminal()) {
            $case->decided_at = now();
        }

        $case->save();

        return $case;
    };
});

it('creates an incomplete verification draft for a verified student', function () {
    $case = $this->service->create($this->student);

    expect($case->exists)->toBeTrue()
        ->and($case->user_id)->toBe($this->student->id)
        ->and($case->status)->toBe(Status::Draft)
        ->and($case->submitted_mobile)->toBe($this->student->mobile)
        ->and($case->national_id_ciphertext)->toBeNull()
        ->and($case->birth_date)->toBeNull()
        ->and($case->requested_program_id)->toBeNull()
        ->and($case->submitted_at)->toBeNull()
        ->and($case->decided_at)->toBeNull();

    $this->assertDatabaseHas('identity_verification_cases', [
        'id' => $case->id,
        'user_id' => $this->student->id,
        'status' => Status::Draft->value,
    ]);
});

it('prevents draft creation when a current case exists', function (
    Status $status,
) {
    ($this->makeCase)($this->student, $status);

    expect(
        fn () => $this->service->create($this->student)
    )->toThrow(
        VerificationDraftConflict::class,
        'The student already has a current verification case.',
    );

    expect(
        $this->student->identityVerificationCases()->count()
    )->toBe(1);
})->with([
    'existing draft' => [Status::Draft],
    'existing submitted case' => [Status::Submitted],
    'existing approved case' => [Status::Approved],
]);

it('allows a new draft after rejection without changing history', function () {
    $rejectedCase = ($this->makeCase)(
        $this->student,
        Status::Rejected,
    );

    $originalAttributes = $rejectedCase->fresh()->getRawOriginal();

    $newCase = $this->service->create($this->student);

    expect($newCase->id)->not->toBe($rejectedCase->id)
        ->and($newCase->status)->toBe(Status::Draft);

    expect($rejectedCase->fresh()->getRawOriginal())
        ->toBe($originalAttributes);

    expect(
        $this->student->identityVerificationCases()->count()
    )->toBe(2);
});

it('updates verification details and encrypts the national id', function () {
    $case = $this->service->create($this->student);

    $updated = $this->service->update(
        $this->student,
        $case->id,
        [
            'national_id' => '0000000019',
            'birth_date' => '2000-05-15',
            'requested_program_id' => $this->program->id,
        ],
    );

    $updated->refresh();

    expect($updated->national_id_ciphertext)
        ->toBe('0000000019')
        ->and($updated->birth_date->format('Y-m-d'))
        ->toBe('2000-05-15')
        ->and($updated->requested_program_id)
        ->toBe($this->program->id)
        ->and($updated->submitted_mobile)
        ->toBe($this->student->mobile)
        ->and($updated->status)
        ->toBe(Status::Draft);

    $storedValue = DB::table('identity_verification_cases')
        ->where('id', $case->id)
        ->value('national_id_ciphertext');

    expect($storedValue)->not->toBe('0000000019');

    expect(Crypt::decryptString($storedValue))
        ->toBe('0000000019');

    expect($updated->toArray())
        ->not->toHaveKey('national_id_ciphertext')
        ->not->toHaveKey('birth_date')
        ->not->toHaveKey('submitted_mobile');
});

it('supports partial updates without clearing existing data', function () {
    $case = $this->service->create($this->student);

    $this->service->update($this->student, $case->id, [
        'national_id' => '0000000019',
    ]);

    $this->service->update($this->student, $case->id, [
        'birth_date' => '2000-05-15',
    ]);

    $updated = $case->fresh();

    expect($updated->national_id_ciphertext)
        ->toBe('0000000019')
        ->and($updated->birth_date->format('Y-m-d'))
        ->toBe('2000-05-15')
        ->and($updated->requested_program_id)
        ->toBeNull();
});

it('returns only verification cases owned by the student', function () {
    $rejected = ($this->makeCase)(
        $this->student,
        Status::Rejected,
    );

    $draft = $this->service->create($this->student);

    $otherStudent = User::factory()->create();

    $this->service->create($otherStudent);

    $history = $this->service->history($this->student);

    expect($history->total())->toBe(2)
        ->and($history->perPage())->toBe(15);

    expect(
        $history->getCollection()->pluck('id')->all()
    )->toBe([
        $draft->id,
        $rejected->id,
    ]);
});

it('allows students to retrieve their own verification case', function () {
    $case = $this->service->create($this->student);

    $result = $this->service->find(
        $this->student,
        $case->id,
    );

    expect($result->id)->toBe($case->id);
});

it('prevents access to another students verification case', function () {
    $otherStudent = User::factory()->create();

    $case = $this->service->create($otherStudent);

    expect(
        fn () => $this->service->find(
            $this->student,
            $case->id,
        )
    )->toThrow(ModelNotFoundException::class);

    expect(
        fn () => $this->service->update(
            $this->student,
            $case->id,
            ['national_id' => '0000000019'],
        )
    )->toThrow(ModelNotFoundException::class);

    expect($case->fresh()->national_id_ciphertext)
        ->toBeNull();
});

it('discovers the verification policy and denies cross-owner access', function () {
    $otherStudent = User::factory()->create();

    $case = $this->service->create($otherStudent);

    expect(
        Gate::forUser($this->student)->allows(
            'view',
            $case,
        )
    )->toBeFalse();

    expect(
        Gate::forUser($this->student)->allows(
            'update',
            $case,
        )
    )->toBeFalse();

    expect(
        Gate::forUser($otherStudent)->allows(
            'update',
            $case,
        )
    )->toBeTrue();
});

it('prevents changes to non-draft verification cases', function (Status $status) {
    $case = ($this->makeCase)($this->student, $status);

    $originalAttributes = $case->fresh()->getRawOriginal();

    expect(
        fn () => $this->service->update(
            $this->student,
            $case->id,
            ['birth_date' => '2001-01-01'],
        )
    )->toThrow(
        VerificationDraftConflict::class,
        'Only draft verification cases can be modified.',
    );

    expect($case->fresh()->getRawOriginal())
        ->toBe($originalAttributes);
})->with([
    'submitted' => [Status::Submitted],
    'approved' => [Status::Approved],
    'rejected' => [Status::Rejected],
]);

it('denies verification workflow access to non-student roles', function (
    string $roleCode,
) {
    $role = Role::query()->firstOrCreate(
        ['code' => $roleCode],
        ['name' => $roleCode],
    );

    $actor = User::factory()->forRole($role)->create();

    $case = $this->service->create($this->student);

    expect(
        fn () => $this->service->create($actor)
    )->toThrow(AuthorizationException::class);

    expect(
        fn () => $this->service->history($actor)
    )->toThrow(AuthorizationException::class);

    expect(
        fn () => $this->service->find($actor, $case->id)
    )->toThrow(AuthorizationException::class);

    expect(
        fn () => $this->service->update(
            $actor,
            $case->id,
            ['birth_date' => '2001-01-01'],
        )
    )->toThrow(AuthorizationException::class);
})->with([
    'teacher',
    'education',
    'store_management',
    'site_admin',
    'support',
]);

it('denies verification workflow access to suspended students', function () {
    $case = $this->service->create($this->student);

    User::query()
        ->whereKey($this->student->id)
        ->update(['status' => UserStatus::Suspended->value]);

    $student = $this->student->fresh();

    expect(
        fn () => $this->service->create($student)
    )->toThrow(AuthorizationException::class);

    expect(
        fn () => $this->service->history($student)
    )->toThrow(AuthorizationException::class);

    expect(
        fn () => $this->service->find($student, $case->id)
    )->toThrow(AuthorizationException::class);

    expect(
        fn () => $this->service->update(
            $student,
            $case->id,
            ['birth_date' => '2001-01-01'],
        )
    )->toThrow(AuthorizationException::class);
});

it('requires a verified mobile for draft mutations', function () {
    $case = $this->service->create($this->student);

    $unverifiedStudent = User::factory()
        ->mobileUnverified()
        ->create();

    expect(
        fn () => $this->service->create($unverifiedStudent)
    )->toThrow(AuthorizationException::class);

    User::query()
        ->whereKey($this->student->id)
        ->update(['mobile_verified_at' => null]);

    expect(
        fn () => $this->service->update(
            $this->student,
            $case->id,
            ['birth_date' => '2000-01-01'],
        )
    )->toThrow(AuthorizationException::class);

    expect(
        $this->service->find($this->student, $case->id)->id
    )->toBe($case->id);
});

it('rechecks the current account state instead of trusting a stale actor', function () {
    User::query()
        ->whereKey($this->student->id)
        ->update(['status' => UserStatus::Suspended->value]);

    expect($this->student->status)->toBe(UserStatus::Active);

    expect(
        fn () => $this->service->create($this->student)
    )->toThrow(AuthorizationException::class);

    expect(
        $this->student->identityVerificationCases()->count()
    )->toBe(0);
});

it('rejects invalid or unsupported draft update data', function (array $payload) {
    $case = $this->service->create($this->student);

    $originalAttributes = $case->fresh()->getRawOriginal();

    expect(
        fn () => $this->service->update(
            $this->student,
            $case->id,
            $payload,
        )
    )->toThrow(ValidationException::class);

    expect($case->fresh()->getRawOriginal())
        ->toBe($originalAttributes);
})->with([
    'invalid national id' => [
        ['national_id' => '0000000018'],
    ],
    'numeric national id' => [
        ['national_id' => 1234567891],
    ],
    'invalid birth date' => [
        ['birth_date' => '2000-02-30'],
    ],
    'future birth date' => [
        ['birth_date' => '9999-12-31'],
    ],
    'unknown program' => [
        ['requested_program_id' => 999999999],
    ],
    'invalid program id' => [
        ['requested_program_id' => 0],
    ],
    'empty payload' => [
        [],
    ],
    'null national id' => [
        ['national_id' => null],
    ],
    'status manipulation' => [
        ['status' => 'approved'],
    ],
    'ownership manipulation' => [
        ['user_id' => 999999999],
    ],
    'mobile manipulation' => [
        ['submitted_mobile' => '+12025550199'],
    ],
    'ciphertext manipulation' => [
        ['national_id_ciphertext' => 'invalid'],
    ],
]);

it('paginates the verification history', function () {
    for ($index = 0; $index < 16; $index++) {
        ($this->makeCase)(
            $this->student,
            Status::Rejected,
        );
    }

    $firstPage = $this->service->history($this->student, 1);
    $secondPage = $this->service->history($this->student, 2);

    expect($firstPage->total())->toBe(16)
        ->and($firstPage->count())->toBe(15)
        ->and($secondPage->count())->toBe(1);
});
