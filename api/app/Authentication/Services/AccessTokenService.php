<?php

namespace App\Authentication\Services;

use App\Models\User;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

final class AccessTokenService
{
    public function issue(User $user, string $deviceName,): NewAccessToken {
        $expiration = (int) config('sanctum.expiration');

        return $user->createToken(
            $deviceName,
            ['*'],
            now()->addMinutes($expiration),
        );
    }

    public function revoke(PersonalAccessToken $token,): void {
        $token->delete();
    }
}
