<?php

namespace App\Authentication\Services;

use App\Authentication\Data\LoginCredentials;
use App\Authentication\Exceptions\AuthenticationFailedException;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

final class PasswordAuthenticationService
{
    public function authenticate(#[SensitiveParameter] LoginCredentials $credentials,): User {
        $user = User::query()->where($credentials->field, $credentials->identifier,)->first();

        if ($user === null || $user->password === null) {
            Hash::make('authentication-timing-placeholder');

            throw new AuthenticationFailedException;
        }

        if (! Hash::check($credentials->password(), $user->password,)) {
            throw new AuthenticationFailedException;
        }

        if ($user->status !== UserStatus::Active) {
            throw new AuthenticationFailedException;
        }

        return $user;
    }
}
