<?php

namespace App\Providers;

use App\Models\Event;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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
        Gate::define('admin', fn (User $user): bool => $user->isAdmin());
        Gate::define('manage-event', fn (User $user, Event $event): bool => $user->canManageEvent($event));
        Gate::define('scan-event', fn (User $user, Event $event): bool => $user->canScanEvent($event));

        RateLimiter::for('scan', fn (Request $request): Limit => Limit::perMinute(240)->by((string) $request->user()?->id ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('public-invitation', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
    }
}
