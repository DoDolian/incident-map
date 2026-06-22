<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class WeatherCacheService
{
    public static function remember(string $key, int $ttlSeconds, callable $callback): mixed
    {
        $storeName = config('weather.cache_store', 'redis');

        try {
            return Cache::store($storeName)->remember($key, $ttlSeconds, $callback);
        } catch (\Throwable $e) {
            Log::debug('Weather cache store unavailable, fallback to default', [
                'store' => $storeName,
                'error' => $e->getMessage(),
            ]);

            return Cache::remember($key, $ttlSeconds, $callback);
        }
    }

    public static function forecastKey(float $lat, float $lon, string $date): string
    {
        return 'weather:forecast:'.round($lat, 2).':'.round($lon, 2).':'.$date;
    }

    public static function archiveKey(float $lat, float $lon, string $date): string
    {
        return 'weather:archive:'.round($lat, 2).':'.round($lon, 2).':'.$date;
    }

    public static function currentKey(float $lat, float $lon): string
    {
        return 'weather:current:'.round($lat, 2).':'.round($lon, 2);
    }
}
