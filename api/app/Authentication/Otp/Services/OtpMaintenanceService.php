<?php

namespace App\Authentication\Otp\Services;

use App\Models\OtpChallenge;
use Illuminate\Support\Facades\DB;

final class OtpMaintenanceService
{
    public function invalidateExpiredChallenges(): int
    {
        $now = now()->toImmutable()->startOfSecond();

        return OtpChallenge::query()
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->where('expires_at', '<=', $now)
            ->update([
                'invalidated_at' => $now,
                'secret_verifier' => null
            ]);
    }

    public function deleteExpiredIpLimits(): int
    {
        return DB::table('otp_ip_limits')
            ->where(
                'expires_at',
                '<=',
                now()->timestamp,
            )
            ->delete();
    }
}
