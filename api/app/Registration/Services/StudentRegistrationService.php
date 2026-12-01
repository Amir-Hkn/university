<?php

namespace App\Registration\Services;

use App\Authentication\Otp\Services\MobileNumberNormalizer;
use App\Authentication\Otp\Services\OtpVerificationService;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;

final class StudentRegistrationService
{
    public function __construct(private readonly OtpVerificationService $otpVerification, private readonly MobileNumberNormalizer $mobileNormalizer) {}

    public function register(string $contextId, string $mobile, #[SensitiveParameter] string $code): ?User {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Student registration must run outside an existing transaction.');
        }

        try {
            $destination = $this->mobileNormalizer->normalize($mobile);
        } catch (InvalidArgumentException) {
            return null;
        }

        return DB::transaction(
            function () use ($contextId, $destination, $code): ?User {
                DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');

                $consumed = $this->otpVerification->consume(
                    contextId: $contextId,
                    mobile: $destination,
                    purpose: OtpPurpose::Registration,
                    code: $code,
                );

                if (! $consumed) {
                    return null;
                }

                if ($this->mobileExists($destination)) {
                    return null;
                }

                $role = $this->resolveStudentRole();

                return $this->createStudent(
                    $destination,
                    $role,
                );
            },
            3,
        );
    }

    private function resolveStudentRole(): Role
    {
        $role = Role::query()->where('code', 'student')->first();

        if ($role === null) {
            throw new LogicException('The student role is not configured.');
        }
        return $role;
    }

    private function mobileExists(string $destination): bool {
        return User::query()->where('mobile', $destination)->exists();
    }

    private function createStudent(string $destination, Role $role): ?User {
        try {
            return DB::transaction(
                function () use ($destination, $role): User {
                    $user = new User;
                    $user->forceFill([
                        'role_id' => $role->id,
                        'mobile' => $destination,
                        'mobile_verified_at' => now(),
                        'status' => UserStatus::Active,
                    ]);

                    if (! $user->save()) {
                        throw new LogicException('Unable to persist the student account.');
                    }
                    return $user;
                },
            );
        } catch (UniqueConstraintViolationException $exception) {
            if ($this->mobileExists($destination)) {
                return null;
            }
            throw $exception;
        }
    }
}
