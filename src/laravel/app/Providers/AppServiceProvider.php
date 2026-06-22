<?php

namespace App\Providers;

use App\Support\RecaptchaConfig;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use MatanYadaev\EloquentSpatial\EloquentSpatial;
use MatanYadaev\EloquentSpatial\Enums\Srid;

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
        RecaptchaConfig::validateProductionConfig();

        EloquentSpatial::setDefaultSrid(Srid::WGS84);

        RateLimiter::for('weather-api', function (Request $request) {
            return Limit::perMinute(config('rate_limiting.weather_api.max_attempts', 30))
                ->by($request->ip());
        });
    }
}
