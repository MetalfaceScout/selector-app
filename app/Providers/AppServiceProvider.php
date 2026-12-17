<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Http::macro('lfstats', fn () => Http::baseUrl(config('services.lfstats.url'))
            ->connectTimeout(3)
            ->timeout(10)
            ->withUserAgent(config('services.lfstats.user_agent'))
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->closeSidebarOnSignIn();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        JsonResource::withoutWrapping();

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Configure rate limiting.
     *
     * Each named limiter keeps its own count per user, so searching does not
     * use up the allowance for requests that reach lfstats.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('lfstats-search', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('lfstats', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });
    }

    /**
     * Start every sign-in with the sidebar closed.
     *
     * The sidebar remembers whether it is open in the `sidebar_state` cookie,
     * which belongs to the browser, not the user. Forgetting it at sign-in
     * stops one operator's choice on a shared touchscreen carrying over to the
     * next, and with no cookie the sidebar starts closed (HandleInertiaRequests).
     */
    protected function closeSidebarOnSignIn(): void
    {
        Event::listen(function (Login $event): void {
            Cookie::expire('sidebar_state');
        });
    }
}
