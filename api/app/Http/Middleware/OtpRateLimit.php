<?php

namespace App\Http\Middleware;

use App\Authentication\Otp\Services\OtpIpRateLimiter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class OtpRateLimit
{
    public function __construct(private readonly OtpIpRateLimiter $rateLimiter) {}

    public function handle(Request $request, Closure $next, string $bucket): Response {
        $ip = $request->ip();

        abort_unless(
            is_string($ip)
            && filter_var($ip, FILTER_VALIDATE_IP) !== false,
            400,
            'Invalid request IP address.',
        );

        $retryAfter = $this->rateLimiter->admit($bucket, $ip);

        if ($retryAfter > 0) {
            return response()->json([
                'message' => 'Too Many Attempts.',
            ], 429)->withHeaders([
                'Retry-After' => (string) $retryAfter,

                'Cache-Control' => 'private, no-store',
            ]);
        }

        return $next($request);
    }
}
