<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        // Model::shouldBeStrict(); // Disabled for translations to work
        Model::automaticallyEagerLoadRelationships();

        // Set default pagination view for admin panel
        // This ensures all pagination in admin panel uses the custom view
        LengthAwarePaginator::defaultView('pagination::admin-bootstrap-5');

        $this->configureTrustedProxies();
        $this->configureRateLimiting();

        // Default {locale} for URL generation. Previously set in routes/web.php,
        // which a warm route cache never loads; LocaleMiddleware still overrides
        // this per request for the localized front-end routes.
        URL::defaults(['locale' => getSafeDefaultLocale()]);
    }

    /**
     * Laravel 11 dropped the RouteServiceProvider that used to define these, and
     * nothing replaced it here - the `api` middleware group contained only
     * SubstituteBindings, so no API route was rate limited at all.
     */
    private function configureRateLimiting(): void
    {
        // General API traffic.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->id ?: $request->ip()));

        // Credential endpoints. Keyed on IP so an attacker cannot sidestep the
        // limit by rotating the submitted email.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(5)
            ->by($request->ip()));

        // Public forms anyone can post to without an account.
        RateLimiter::for('public-form', fn (Request $request) => [
            Limit::perMinute(5)->by('minute:'.$request->ip()),
            Limit::perHour(30)->by('hour:'.$request->ip()),
        ]);

        // Endpoints that send mail to an address supplied in the request.
        // Without a limit these are a spam relay and a cost problem.
        RateLimiter::for('auth-email', fn (Request $request) => [
            Limit::perMinute(3)->by('minute:'.$request->ip()),
            Limit::perHour(10)->by('hour:'.$request->ip()),
        ]);
    }

    /**
     * Behind a proxy every visitor would share its address, and with it one
     * rate limit. X-Forwarded-Host stays untrusted: a visitor can send it, and
     * it would end up in password reset links.
     */
    private function configureTrustedProxies(): void
    {
        $proxies = config('app.trusted_proxies');

        if (is_string($proxies) && $proxies !== '') {
            // '*' would trust the whole X-Forwarded-For chain, forged part included.
            TrustProxies::at($proxies === '*' ? 'REMOTE_ADDR' : $proxies);
        }

        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
    }
}
