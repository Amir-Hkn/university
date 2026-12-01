<?php

namespace App\Authentication\Otp\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

final class OtpIpRateLimiter
{
    /**
     * Return zero if admitted, or retry delay in seconds.
     */
    public function admit(string $bucket, string $ip): int {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('OTP IP rate limiting requires an independent transaction boundary.');
        }

        [$limit, $windowSeconds] = match ($bucket) {
            'send' => [
                config('otp.rate_limits.send_per_ip_per_hour'),
                3600,
            ],
            'verify' => [
                config('otp.rate_limits.verify_per_ip_per_minute'),
                60,
            ],
            default => throw new InvalidArgumentException('Unsupported OTP rate limit bucket.')
        };

        if (! is_int($limit) || $limit < 1) {
            throw new LogicException('Invalid OTP IP rate limit configuration.');
        }

        $packedIp = inet_pton($ip);

        if ($packedIp === false) {
            throw new InvalidArgumentException('Invalid IP address.');
        }

        $key = config('app.key');

        if (! is_string($key) || $key === '') {
            throw new LogicException('Missing application key.');
        }

        $ipHash = hash_hmac(
            'sha256',
            'university:otp:ip:'.$packedIp,
            $key,
        );

        $now = now()->timestamp;
        $expiresAt = $now + $windowSeconds;
        $admitted = DB::connection()->selectOne(
            <<<'SQL'
                INSERT INTO otp_ip_limits (
                    bucket,
                    ip_hash,
                    hits,
                    expires_at
                )
                VALUES (?, ?, 1, ?)

                ON CONFLICT (bucket, ip_hash)
                DO UPDATE SET
                    hits = CASE
                        WHEN otp_ip_limits.expires_at <= ?
                        THEN 1
                        ELSE otp_ip_limits.hits + 1
                    END,

                    expires_at = CASE
                        WHEN otp_ip_limits.expires_at <= ?
                        THEN EXCLUDED.expires_at
                        ELSE otp_ip_limits.expires_at
                    END

                WHERE otp_ip_limits.expires_at <= ?
                    OR otp_ip_limits.hits < ?

                RETURNING hits, expires_at
            SQL,
            [
                $bucket,
                $ipHash,
                $expiresAt,
                $now,
                $now,
                $now,
                $limit,
            ],
            false,
        );

        if ($admitted !== null) {
            return 0;
        }

        $currentExpiration = DB::table('otp_ip_limits')
            ->useWritePdo()
            ->where('bucket', $bucket)
            ->where('ip_hash', $ipHash)
            ->value('expires_at');

        return max(
            1,
            min(
                $windowSeconds,
                (int) $currentExpiration - now()->timestamp,
            ),
        );
    }
}
