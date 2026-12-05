<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class IdentityVerificationHttpContract
{
    public static function appliesTo(Request $request): bool
    {
        return $request->is(
            'api/student/identity-verifications',
            'api/student/identity-verifications/*',
            'api/student/identity-verification/programs'
        );
    }

    public function handle(Request $request, Closure $next): Response {
        if (! self::appliesTo($request)) {
            return $next($request);
        }

        $request->headers->set(
            'Accept',
            'application/json'
        );

        $response = $next($request);

        $response->headers->set(
            'Cache-Control',
            'private, no-store'
        );

        return $response;
    }
}
