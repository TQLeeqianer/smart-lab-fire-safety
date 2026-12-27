<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsurePermission;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Times are stored in UTC; pages and messages show them in the lab's own timezone.
        Carbon::macro('local', fn () => $this->copy()->timezone(config('app.operational_timezone')));

        // Everyone on the campus Wi-Fi shares one address, so wrong guesses are counted per account. The wider limit
        // per address still stops someone trying many accounts.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('account|'.Str::lower($request->string('email')->toString()).'|'.$request->ip()),
            Limit::perMinute(60)->by('address|'.$request->ip()),
        ]);

        // Re-run admin route checks on every Livewire action, not only on page load.
        Livewire::addPersistentMiddleware([EnsureAdministrator::class, EnsurePermission::class]);
    }
}
