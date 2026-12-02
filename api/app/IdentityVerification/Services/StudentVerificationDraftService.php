<?php

namespace App\IdentityVerification\Services;

use App\Domain\Identity\Validators\BirthDateValidator;
use App\Domain\Identity\Validators\NationalIdValidator;
use App\Enums\IdentityVerificationStatus;
use App\Exceptions\Identity\VerificationDraftConflict;
use App\Models\IdentityVerificationCase;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;
use SensitiveParameter;

final class StudentVerificationDraftService
{
    public function __construct(private readonly NationalIdValidator $nationalIdValidator, private readonly BirthDateValidator $birthDateValidator) {}

    public function create(User $actor): IdentityVerificationCase
    {
        try {
            return DB::transaction(function () use ($actor) {
                $student = $this->lockStudent($actor);

                Gate::forUser($student)->authorize('create', IdentityVerificationCase::class);

                $currentCaseExists = $student
                    ->identityVerificationCases()
                    ->whereIn('status', [
                        IdentityVerificationStatus::Draft->value,
                        IdentityVerificationStatus::Submitted->value,
                        IdentityVerificationStatus::Approved->value,
                    ])
                    ->exists();

                if ($currentCaseExists) {
                    throw VerificationDraftConflict::currentCaseExists();
                }

                $verificationCase = new IdentityVerificationCase;

                $verificationCase->user_id = $student->id;
                $verificationCase->status = IdentityVerificationStatus::Draft;
                $verificationCase->submitted_mobile = $student->mobile;

                $this->persist($verificationCase);

                return $verificationCase;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->errorInfo[2] ?? '', 'ivc_one_current_case_per_user_unique')) {
                throw VerificationDraftConflict::currentCaseExists();
            }

            throw $exception;
        }
    }

    public function history(User $actor, int $page = 1): LengthAwarePaginator {
        $student = User::query()->findOrFail($actor->getKey());

        Gate::forUser($student)->authorize('viewAny', IdentityVerificationCase::class);

        return $student->identityVerificationCases()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(
                15,
                ['*'],
                'page',
                max(1, $page),
            );
    }

    public function find(User $actor, int $caseId): IdentityVerificationCase {
        $student = User::query()->findOrFail($actor->getKey());

        Gate::forUser($student)->authorize('viewAny', IdentityVerificationCase::class);

        $verificationCase = $student->identityVerificationCases()->findOrFail($caseId);

        Gate::forUser($student)->authorize('view', $verificationCase);

        return $verificationCase;
    }

    public function update(User $actor, int $caseId, #[SensitiveParameter] array $data): IdentityVerificationCase {
        return DB::transaction(function () use ($actor, $caseId, $data) {
            $student = $this->lockStudent($actor);

            Gate::forUser($student)->authorize(
                'viewAny',
                IdentityVerificationCase::class,
            );

            $verificationCase = $student
                ->identityVerificationCases()
                ->lockForUpdate()
                ->findOrFail($caseId);

            Gate::forUser($student)->authorize('update', $verificationCase);

            if ($verificationCase->status !== IdentityVerificationStatus::Draft) {
                throw VerificationDraftConflict::caseIsNotDraft();
            }

            $validated = $this->validatePatch($data);

            if (array_key_exists('national_id', $validated)) {
                $verificationCase->national_id_ciphertext = $validated['national_id'];
            }

            if (array_key_exists('birth_date', $validated)) {
                $verificationCase->birth_date = $validated['birth_date'];
            }

            if (array_key_exists('requested_program_id', $validated)) {
                $verificationCase->requested_program_id = (int) $validated['requested_program_id'];
            }

            $verificationCase->submitted_mobile = $student->mobile;

            $this->persist($verificationCase);

            return $verificationCase;
        });
    }

    private function lockStudent(User $actor): User
    {
        return User::query()
            ->lockForUpdate()
            ->findOrFail($actor->getKey());
    }

    private function validatePatch(#[SensitiveParameter] array $data): array {
        $allowedFields = [
            'national_id',
            'birth_date',
            'requested_program_id',
        ];

        if ($data === [] || array_diff(array_keys($data), $allowedFields) !== []) {
            throw ValidationException::withMessages([
                'data' => [
                    'Provide at least one supported verification field.',
                ],
            ]);
        }

        return Validator::make($data, [
            'national_id' => [
                'bail',
                'sometimes',
                'required',
                'string',
                function (string $attribute, #[SensitiveParameter] mixed $value, Closure $fail): void {
                    if (! $this->nationalIdValidator->isValid($value)) {
                        $fail('The national ID is invalid.');
                    }
                },
            ],

            'birth_date' => [
                'bail',
                'sometimes',
                'required',
                'string',
                function (string $attribute, #[SensitiveParameter] mixed $value, Closure $fail): void {
                    if (! $this->birthDateValidator->isValid(
                        $value,
                        now('Asia/Tehran'),
                    )) {
                        $fail('The birth date is invalid.');
                    }
                },
            ],

            'requested_program_id' => [
                'bail',
                'sometimes',
                'required',
                'integer',
                'min:1',
                'exists:academic_programs,id',
            ],
        ])->validate();
    }

    private function persist(IdentityVerificationCase $verificationCase): void {
        if (! $verificationCase->save()) {
            throw new LogicException('Unable to persist the verification case.');
        }
    }
}
