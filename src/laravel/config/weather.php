<?php

return [
    'cache_store' => env('WEATHER_CACHE_STORE', 'redis'),
    'cache_ttl_seconds' => (int) env('WEATHER_CACHE_TTL', 3600),
    'forecast_cache_ttl_seconds' => (int) env('WEATHER_FORECAST_CACHE_TTL', 10800),
];
