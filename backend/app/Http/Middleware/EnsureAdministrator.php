<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdministrator
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user && $request->is('admin/*')) {
            return redirect()->route('admin.login');
        }

        if (! $user || $user->user_status !== 'Active' || ! $user->hasPermission('admin.access')) {
            abort(403, 'Administrator access is required.');
        }

        return $next($request);
    }
}
