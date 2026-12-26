<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs blocked customers out, even if they still have a valid token.
 */
class EnsureUserIsNotBlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->blocked_at !== null, 401, 'This account is blocked.');

        return $next($request);
    }
}
