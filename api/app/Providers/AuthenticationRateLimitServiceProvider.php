<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AuthenticationRateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for(
            'password-login',
            function (Request $request): array {
                $limits = [
                    Limit::perMinute(20)->by('ip:'.$request->ip()),
                ];

                $identifier = $request->input('identifier');

                if (is_string($identifier) && strlen($identifier) <= 254 && trim($identifier) !== '') {
                    $normalizedIdentifier = strtolower(trim($identifier),);

                    $limits[] = Limit::perMinute(5)->by('identifier:'.$this->hashKey($normalizedIdentifier,),);
                }

                return $limits;
            },
        );

        RateLimiter::for(
            'token-refresh',
            function (Request $request): array {
                $limits = [
                    Limit::perMinute(10)->by('ip:'.$request->ip()),
                ];

                $refreshToken = $request->input('refresh_token');

                if (is_string($refreshToken) && preg_match('/\A[a-f0-9]{64}\z/', $refreshToken,) === 1) {
                    $limits[] = Limit::perMinute(10)->by('token:'.$this->hashKey($refreshToken),);
                }

                return $limits;
            },
        );

        RateLimiter::for(
            'token-revoke',
            fn (Request $request): Limit => Limit::perMinute(30)->by('ip:'.$request->ip()),
        );

        RateLimiter::for(
            'authenticated-api',
            function (Request $request): Limit {
                $user = $request->user();

                $key = $user !== null
                    ? 'user:'.$user->getAuthIdentifier()
                    : 'ip:'.$request->ip();

                return Limit::perMinute(60)->by($key);
            },
        );

        RateLimiter::for(
            'otp-send',
            fn (Request $request): Limit => Limit::perHour(
                config('otp.rate_limits.send_per_ip_per_hour'),
            )->by('ip:'.$request->ip()),
        );

        RateLimiter::for(
            'otp-verify',
            fn (Request $request): Limit => Limit::perMinute(
                config('otp.rate_limits.verify_per_ip_per_minute'),
            )->by('ip:'.$request->ip()),
        );
    }

    private function hashKey(string $value): string
    {
        return hash_hmac(
            'sha256',
            $value,
            (string) config('app.key'),
        );
    }
}
