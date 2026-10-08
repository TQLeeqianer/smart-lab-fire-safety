<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        abort_unless($request->user()?->user_status === 'Active' && $request->user()->hasPermission($permission), 403, 'Permission denied.');

        return $next($request);
    }
}
