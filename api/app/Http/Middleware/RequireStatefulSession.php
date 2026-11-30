<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireStatefulSession
{
    public function handle(Request $request, Closure $next,): Response {
        abort_unless(
            $request->hasSession(),
            403,
            'A stateful session is required.',
        );

        return $next($request);
    }
}
