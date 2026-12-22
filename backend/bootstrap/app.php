<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureActiveApiUser;
use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsurePermission;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AssignRequestId::class);
        // The https tunnel (cloudflared) runs on this machine and forwards to it. Trusting it makes links and assets
        // https too: an iPhone blocks http assets on an https page and only shares its location over https.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->alias(['admin' => EnsureAdministrator::class, 'permission' => EnsurePermission::class, 'active.api' => EnsureActiveApiUser::class]);
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
