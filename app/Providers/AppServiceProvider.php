<?php

namespace App\Providers;

use App\Models\Document;
use App\Models\Grade;
use App\Policies\DocumentPolicy;
use App\Policies\GradePolicy;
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
        Gate::policy(Grade::class, GradePolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);

        // General API rate limit: 60 requests / minute per authenticated user or IP
        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute(60)->by((string) ($request->user()?->id ?: $request->ip()));
        });

        // Strict auth brute-force protection: 5 login attempts / minute per email + IP
        RateLimiter::for('auth', function (Request $request): Limit {
            $email = strtolower((string) $request->input('email', 'guest'));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        // Upload rate limit: 10 uploads / minute per authenticated user or IP
        RateLimiter::for('upload', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) ($request->user()?->id ?: $request->ip()));
        });
    }
}
