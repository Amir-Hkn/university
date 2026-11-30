<?php

namespace App\Authentication\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

final class AccessTokenService
{
    public function issue(
        User $user, string $deviceName, ?CarbonInterface $deadline = null,): NewAccessToken {
        $expiration = (int) config('sanctum.expiration');

        $expiresAt = now()->addMinutes($expiration);

        if ($deadline !== null && $deadline->lt($expiresAt)) {
            $expiresAt = $deadline;
        }

        return $user->createToken(
            $deviceName,
            ['*'],
            $expiresAt,
        );
    }

    public function revoke(PersonalAccessToken $token,): void {
        $token->delete();
    }
}
