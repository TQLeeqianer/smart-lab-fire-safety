<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveApiUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->user_status !== 'Active') {
            abort(403, 'An active user account is required.');
        }

        return $next($request);
    }
}
