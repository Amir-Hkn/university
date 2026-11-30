<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireActiveAccount
{
    public function handle(Request $request, Closure $next,): Response {
        abort_unless(
            $request->user()?->status === UserStatus::Active,
            403,
            'Account is not active.',
        );

        return $next($request);
    }
}
