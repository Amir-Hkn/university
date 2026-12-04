<?php

namespace App\Policies;

use App\Enums\UserStatus;
use App\Models\IdentityVerificationCase;
use App\Models\User;

final class IdentityVerificationCasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isActiveStudent($user);
    }

    public function view(User $user, IdentityVerificationCase $verificationCase): bool {
        return $this->viewAny($user) && $user->id === $verificationCase->user_id;
    }

    public function create(User $user): bool
    {
        return $this->isActiveStudent($user) && $this->hasVerifiedMobile($user);
    }

    public function update(User $user, IdentityVerificationCase $verificationCase): bool {
        return $this->create($user) && $user->id === $verificationCase->user_id;
    }

    private function isActiveStudent(User $user): bool
    {
        return $user->status === UserStatus::Active && $user->role?->code === 'student';
    }

    private function hasVerifiedMobile(User $user): bool
    {
        return is_string($user->mobile) && $user->mobile !== '' && $user->mobile_verified_at !== null;
    }
}
