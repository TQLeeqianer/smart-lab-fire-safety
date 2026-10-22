<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsurePermission;
use Illuminate\Support\Carbon;
use Illuminate\Support\ServiceProvider;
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

        // Re-run admin route checks on every Livewire action, not only on page load.
        Livewire::addPersistentMiddleware([EnsureAdministrator::class, EnsurePermission::class]);
    }
}
