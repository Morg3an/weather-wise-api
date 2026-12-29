<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\IpUtils;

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
        RateLimiter::for('weather', function (Request $request) {
            // On Render, the first address is Cloudflare's and the second is the visitor's.
            // Any after that come from the visitor and can be made up.
            $ip = $request->ips()[1] ?? $request->ip();

            // Keep IPv4 whole, but count an IPv6 /64 block as one visitor: one home gets all of it.
            $visitor = IpUtils::anonymize($ip, 0, 8);

            return [
                Limit::perMinute(30)->by($visitor),
                // Without this, one visitor could use up the daily OpenWeather quota.
                Limit::perDay(300)->by('day:'.$visitor),
            ];
        });
    }
}
