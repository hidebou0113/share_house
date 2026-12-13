<?php

namespace App\Providers;

use App\Models\User;
use App\Support\JapanClock;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        Model::shouldBeStrict(! $this->app->isProduction());

        // The master account has every administrator power; only it passes the master gate.
        Gate::define('admin', fn (User $user): bool => $user->isAdmin());
        Gate::define('master', fn (User $user): bool => $user->isMaster());
        // Check residency here too, so the gate stays safe even when used outside the resident middleware group.
        Gate::define('resident', fn (User $user): bool => $user->isResidentOn(app(JapanClock::class)->today()));

        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::lower(trim((string) $request->input('email')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });
    }
}
