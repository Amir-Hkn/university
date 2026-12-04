<?php

use App\Enums\IdentityVerificationStatus as Status;
use App\Models\AcademicProgram;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->student = User::factory()->create();

    $this->program = AcademicProgram::create([
        'code' => 'TEST-IDENTITY-UNIQUENESS',
        'name' => 'Computer Engineering',
        'degree_level' => 'bachelor',
    ]);

    $this->caseData = function (
        User $student,
        Status $status,
    ): array {
        if ($status === Status::Draft) {
            return [
                'user_id' => $student->id,
                'status' => $status->value,
            ];
        }

        return [
            'user_id' => $student->id,
            'requested_program_id' => $this->program->id,
            'national_id_ciphertext' => Crypt::encryptString(
                '0000000019'
            ),
            'birth_date' => '2000-01-01',
            'submitted_mobile' => $student->mobile,
            'status' => $status->value,
            'submitted_at' => now()->subHour(),
            'decided_at' => $status->isTerminal()
                ? now()
                : null,
        ];
    };
});

it('prevents multiple non-rejected cases for the same student', function (
    Status $existingStatus,
    Status $newStatus,
) {
    DB::table('identity_verification_cases')->insert(
        ($this->caseData)(
            $this->student,
            $existingStatus,
        )
    );

    expect(
        fn () => DB::transaction(
            fn () => DB::table('identity_verification_cases')
                ->insert(
                    ($this->caseData)(
                        $this->student,
                        $newStatus,
                    )
                )
        )
    )->toThrow(
        QueryException::class,
        'ivc_one_current_case_per_user_unique',
    );

    expect(
        $this->student->identityVerificationCases()->count()
    )->toBe(1);
})->with([
    'draft and draft' => [
        Status::Draft, Status::Draft,
    ],
    'draft and submitted' => [
        Status::Draft, Status::Submitted,
    ],
    'draft and approved' => [
        Status::Draft, Status::Approved,
    ],
    'submitted and draft' => [
        Status::Submitted, Status::Draft,
    ],
    'submitted and submitted' => [
        Status::Submitted, Status::Submitted,
    ],
    'submitted and approved' => [
        Status::Submitted, Status::Approved,
    ],
    'approved and draft' => [
        Status::Approved, Status::Draft,
    ],
    'approved and submitted' => [
        Status::Approved, Status::Submitted,
    ],
    'approved and approved' => [
        Status::Approved, Status::Approved,
    ],
]);

it('allows a new draft after rejection', function () {
    DB::table('identity_verification_cases')->insert(
        ($this->caseData)(
            $this->student,
            Status::Rejected,
        )
    );

    DB::table('identity_verification_cases')->insert(
        ($this->caseData)(
            $this->student,
            Status::Draft,
        )
    );

    expect(
        $this->student->identityVerificationCases()->count()
    )->toBe(2);
});

it('preserves multiple rejected historical cases', function () {
    for ($index = 0; $index < 3; $index++) {
        DB::table('identity_verification_cases')->insert(
            ($this->caseData)(
                $this->student,
                Status::Rejected,
            )
        );
    }

    expect(
        $this->student->identityVerificationCases()
            ->where('status', Status::Rejected->value)
            ->count()
    )->toBe(3);
});

it('allows different students to have their own drafts', function () {
    $secondStudent = User::factory()->create();

    foreach ([$this->student, $secondStudent] as $student) {
        DB::table('identity_verification_cases')->insert(
            ($this->caseData)(
                $student,
                Status::Draft,
            )
        );
    }

    expect(
        DB::table('identity_verification_cases')->count()
    )->toBe(2);
});

it('allows valid state updates on the same verification case', function () {
    $caseId = DB::table('identity_verification_cases')
        ->insertGetId(
            ($this->caseData)(
                $this->student,
                Status::Draft,
            )
        );

    DB::table('identity_verification_cases')
        ->where('id', $caseId)
        ->update(
            ($this->caseData)(
                $this->student,
                Status::Submitted,
            )
        );

    DB::table('identity_verification_cases')
        ->where('id', $caseId)
        ->update([
            'status' => Status::Rejected->value,
            'decided_at' => now(),
        ]);

    DB::table('identity_verification_cases')->insert(
        ($this->caseData)(
            $this->student,
            Status::Draft,
        )
    );

    expect(
        $this->student->identityVerificationCases()->count()
    )->toBe(2);
});

it('prevents status updates that violate current case uniqueness', function () {
    DB::table('identity_verification_cases')->insert(
        ($this->caseData)(
            $this->student,
            Status::Draft,
        )
    );

    $historicalCaseId = DB::table('identity_verification_cases')
        ->insertGetId(
            ($this->caseData)(
                $this->student,
                Status::Rejected,
            )
        );

    expect(
        fn () => DB::transaction(
            fn () => DB::table('identity_verification_cases')
                ->where('id', $historicalCaseId)
                ->update([
                    'status' => Status::Submitted->value,
                    'decided_at' => null,
                ])
        )
    )->toThrow(
        QueryException::class,
        'ivc_one_current_case_per_user_unique',
    );

    expect(
        DB::table('identity_verification_cases')
            ->where('id', $historicalCaseId)
            ->value('status')
    )->toBe(Status::Rejected->value);
});
