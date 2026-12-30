<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->trustProxies();
        $this->configureRateLimits();
        $this->definePermissions();
    }

    /** Without this the audit log and the rate limits see the proxy instead of the client. */
    private function trustProxies(): void
    {
        if ($proxies = config('app.trusted_proxies')) {
            TrustProxies::at($proxies);
            TrustProxies::withHeaders(
                Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO
            );
        }
    }

    private function definePermissions(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->hasPermission($permission));
        }
    }

    private function configureRateLimits(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = $request->input('email');
            $email = is_string($email) ? mb_strtolower(trim($email)) : '';

            return [
                Limit::perMinute(5)->by('account:'.sha1($email.'|'.$request->ip())),
                Limit::perHour(20)->by('account-hour:'.sha1($email.'|'.$request->ip())),
                // Guessing from many addresses. High enough that one address alone cannot lock somebody out.
                Limit::perHour(100)->by('account-total:'.sha1($email)),
                Limit::perMinute(30)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('invitation', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('password', fn (Request $request) => Limit::perMinute(5)->by($request->user()->id));
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(300)->by($request->user()->id));
        // Whole tables are read or files are generated.
        RateLimiter::for('heavy', fn (Request $request) => Limit::perMinute(60)->by($request->user()->id));
        // Every request costs money at the provider.
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(20)->by($request->user()->id));

        RateLimiter::for('register', fn (Request $request) => Limit::perHour(20)->by($request->ip()));
    }
}
