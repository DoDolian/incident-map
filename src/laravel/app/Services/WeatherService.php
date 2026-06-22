<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WeatherService
{
    private const OPEN_METEO_TIMEOUT = 8;

    private const METNO_URL = 'https://api.met.no/weatherapi/locationforecast/2.0/compact';

    public static function fetchCurrent(float $lat, float $lon): ?array
    {
        $ttl = (int) config('weather.cache_ttl_seconds', 3600);

        return WeatherCacheService::remember(
            WeatherCacheService::currentKey($lat, $lon),
            $ttl,
            fn () => self::fetchCurrentUncached($lat, $lon)
        );
    }

    private static function fetchCurrentUncached(float $lat, float $lon): ?array
    {
        return self::fetchFromOpenMeteo($lat, $lon) ?? self::fetchFromMetNo($lat, $lon);
    }

    /**
     * Данные для панели на карте: погода, ветер, качество воздуха.
     */
    public static function fetchMapPanel(float $lat, float $lon): array
    {
        $weather = self::fetchCurrent($lat, $lon);
        $airQuality = self::fetchAirQuality($lat, $lon);

        $sources = array_filter([
            $weather['source'] ?? null,
            $airQuality ? ($airQuality['source'] ?? 'open-meteo-air') : null,
        ]);

        return [
            'source' => $weather['source'] ?? ($airQuality ? 'open-meteo-air' : 'unavailable'),
            'sources_tried' => ['open-meteo', 'met.no'],
            'sources_used' => array_values(array_unique($sources)),
            'weather' => $weather,
            'air_quality' => $airQuality,
            'wind' => $weather ? [
                'direction' => $weather['wind_direction'] ?? 0,
                'speed' => $weather['wind_speed'] ?? 0,
            ] : null,
            'available' => (bool) ($weather || $airQuality),
        ];
    }

    public static function fetchAirQuality(float $lat, float $lon): ?array
    {
        try {
            $response = Http::timeout(self::OPEN_METEO_TIMEOUT)
                ->withHeaders(['User-Agent' => self::userAgent()])
                ->get('https://air-quality-api.open-meteo.com/v1/air-quality', [
                    'latitude' => $lat,
                    'longitude' => $lon,
                    'hourly' => 'pm2_5,pm10',
                    'timezone' => 'auto',
                    'forecast_days' => 1,
                ]);

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json();

            return [
                'pm25' => $data['hourly']['pm2_5'][0] ?? null,
                'pm10' => $data['hourly']['pm10'][0] ?? null,
                'source' => 'open-meteo-air',
            ];
        } catch (\Exception $e) {
            Log::warning('Air quality API failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Почасовые данные на конкретный момент (для расчёта риска клещей).
     */
    public static function fetchHourlyWeatherData(float $latitude, float $longitude, string $datetime): ?array
    {
        $date = Carbon::parse($datetime);

        $openMeteo = self::fetchOpenMeteoHourly($latitude, $longitude, $date);
        if ($openMeteo) {
            return $openMeteo;
        }

        return self::fetchMetNoHourly($latitude, $longitude, $date);
    }

    /**
     * Прогноз по часам на несколько дней (для TickRiskForecastService).
     */
    public static function fetchForecastDays(float $lat, float $lon, int $days = 7): array
    {
        $openMeteo = self::fetchOpenMeteoMultiDay($lat, $lon, $days);
        if (! empty($openMeteo)) {
            return $openMeteo;
        }

        return self::fetchMetNoForecastDays($lat, $lon, $days);
    }

    private static function userAgent(): string
    {
        $app = config('app.name', 'incident-map');
        $url = config('app.url', 'http://localhost');

        return "{$app}/1.0 ({$url}; weather-proxy)";
    }

    private static function fetchFromOpenMeteo(float $lat, float $lon): ?array
    {
        try {
            $response = Http::timeout(self::OPEN_METEO_TIMEOUT)
                ->withHeaders(['User-Agent' => self::userAgent()])
                ->get('https://api.open-meteo.com/v1/forecast', [
                    'latitude' => $lat,
                    'longitude' => $lon,
                    'current_weather' => 'true',
                    'hourly' => 'temperature_2m,relative_humidity_2m,soil_temperature_6cm,soil_moisture_3_9cm',
                    'timezone' => 'auto',
                ]);

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json();
            $current = $data['current_weather'] ?? [];
            $hourIndex = 0;

            if (! empty($current['time']) && ! empty($data['hourly']['time'])) {
                $idx = array_search($current['time'], $data['hourly']['time'], true);
                if ($idx !== false) {
                    $hourIndex = $idx;
                }
            }

            return [
                'temperature' => $current['temperature'] ?? ($data['hourly']['temperature_2m'][$hourIndex] ?? 0),
                'humidity' => $data['hourly']['relative_humidity_2m'][$hourIndex] ?? 65,
                'wind_speed' => $current['windspeed'] ?? 0,
                'wind_direction' => $current['winddirection'] ?? 0,
                'weather_code' => $current['weathercode'] ?? 0,
                'soil_temperature' => $data['hourly']['soil_temperature_6cm'][$hourIndex] ?? null,
                'soil_moisture' => $data['hourly']['soil_moisture_3_9cm'][$hourIndex] ?? null,
                'source' => 'open-meteo',
            ];
        } catch (\Exception $e) {
            Log::warning('Open-Meteo forecast unavailable', ['error' => $e->getMessage()]);

            return null;
        }
    }

    private static function fetchFromMetNo(float $lat, float $lon): ?array
    {
        $timeseries = self::fetchMetNoTimeseries($lat, $lon);
        if (empty($timeseries)) {
            return null;
        }

        $entry = $timeseries[0];
        $details = $entry['data']['instant']['details'] ?? [];
        $symbol = $entry['data']['next_1_hours']['summary']['symbol_code']
            ?? $entry['data']['next_6_hours']['summary']['symbol_code']
            ?? 'cloudy';

        return [
            'temperature' => $details['air_temperature'] ?? 0,
            'humidity' => $details['relative_humidity'] ?? 65,
            'wind_speed' => ($details['wind_speed'] ?? 0) * 3.6,
            'wind_direction' => $details['wind_from_direction'] ?? 0,
            'weather_code' => self::symbolToWeatherCode($symbol),
            'soil_temperature' => ($details['air_temperature'] ?? 10) - 2,
            'soil_moisture' => min(1.0, ($details['relative_humidity'] ?? 50) / 100 * 0.6),
            'source' => 'met.no',
        ];
    }

    private static function fetchMetNoTimeseries(float $lat, float $lon): ?array
    {
        try {
            $response = Http::timeout(12)
                ->withHeaders(['User-Agent' => self::userAgent()])
                ->get(self::METNO_URL, [
                    'lat' => $lat,
                    'lon' => $lon,
                ]);

            if (! $response->successful()) {
                Log::warning('Met.no API failed', ['status' => $response->status()]);

                return null;
            }

            return $response->json()['properties']['timeseries'] ?? null;
        } catch (\Exception $e) {
            Log::warning('Met.no API error', ['error' => $e->getMessage()]);

            return null;
        }
    }

    private static function fetchOpenMeteoHourly(float $lat, float $lon, Carbon $date): ?array
    {
        try {
            $response = Http::timeout(self::OPEN_METEO_TIMEOUT)
                ->withHeaders(['User-Agent' => self::userAgent()])
                ->get('https://api.open-meteo.com/v1/forecast', [
                    'latitude' => $lat,
                    'longitude' => $lon,
                    'start_date' => $date->format('Y-m-d'),
                    'end_date' => $date->format('Y-m-d'),
                    'hourly' => 'temperature_2m,relative_humidity_2m,weather_code,soil_temperature_6cm,soil_moisture_3_9cm',
                    'timezone' => 'auto',
                ]);

            if ($response->failed() || empty($response['hourly']['time'])) {
                return null;
            }

            $data = $response->json();
            $hourIndex = $date->hour;

            if (! isset($data['hourly']['time'][$hourIndex])) {
                return null;
            }

            return [
                'datetime' => $data['hourly']['time'][$hourIndex],
                'temperature_2m' => $data['hourly']['temperature_2m'][$hourIndex] ?? null,
                'relative_humidity_2m' => $data['hourly']['relative_humidity_2m'][$hourIndex] ?? null,
                'weather_code' => $data['hourly']['weather_code'][$hourIndex] ?? 0,
                'soil_temperature_6cm' => $data['hourly']['soil_temperature_6cm'][$hourIndex] ?? null,
                'soil_moisture_3_9cm' => $data['hourly']['soil_moisture_3_9cm'][$hourIndex] ?? null,
                'source' => 'open-meteo',
            ];
        } catch (\Exception $e) {
            return null;
        }
    }

    private static function fetchMetNoHourly(float $lat, float $lon, Carbon $date): ?array
    {
        $timeseries = self::fetchMetNoTimeseries($lat, $lon);
        if (empty($timeseries)) {
            return null;
        }

        $target = $date->copy()->startOfHour();
        $entry = null;

        foreach ($timeseries as $item) {
            $time = Carbon::parse($item['time']);
            if ($time->equalTo($target) || ($entry === null && $time->greaterThanOrEqualTo($target))) {
                $entry = $item;
                if ($time->equalTo($target)) {
                    break;
                }
            }
        }

        $entry ??= $timeseries[0] ?? null;
        if (! $entry) {
            return null;
        }

        $details = $entry['data']['instant']['details'] ?? [];
        $symbol = $entry['data']['next_1_hours']['summary']['symbol_code'] ?? 'cloudy';
        $humidity = $details['relative_humidity'] ?? 50;

        return [
            'datetime' => $entry['time'],
            'temperature_2m' => $details['air_temperature'] ?? 0,
            'relative_humidity_2m' => $humidity,
            'weather_code' => self::symbolToWeatherCode($symbol),
            'soil_temperature_6cm' => ($details['air_temperature'] ?? 10) - 2,
            'soil_moisture_3_9cm' => min(1.0, $humidity / 100 * 0.6),
            'source' => 'met.no',
        ];
    }

    private static function fetchOpenMeteoMultiDay(float $lat, float $lon, int $days): array
    {
        try {
            $start = now()->format('Y-m-d');
            $end = now()->addDays($days - 1)->format('Y-m-d');

            $response = Http::timeout(15)
                ->withHeaders(['User-Agent' => self::userAgent()])
                ->get('https://api.open-meteo.com/v1/forecast', [
                    'latitude' => $lat,
                    'longitude' => $lon,
                    'start_date' => $start,
                    'end_date' => $end,
                    'hourly' => 'temperature_2m,relative_humidity_2m,weather_code,soil_temperature_6cm,soil_moisture_3_9cm',
                    'timezone' => 'auto',
                ]);

            if ($response->failed() || empty($response['hourly']['time'])) {
                return [];
            }

            return self::groupHourlyByDay($response->json(), 'open-meteo');
        } catch (\Exception $e) {
            return [];
        }
    }

    private static function fetchMetNoForecastDays(float $lat, float $lon, int $days): array
    {
        $timeseries = self::fetchMetNoTimeseries($lat, $lon);
        if (empty($timeseries)) {
            return [];
        }

        $hourly = ['time' => [], 'temperature_2m' => [], 'relative_humidity_2m' => [], 'weather_code' => [], 'soil_temperature_6cm' => [], 'soil_moisture_3_9cm' => []];

        foreach ($timeseries as $entry) {
            $time = Carbon::parse($entry['time']);
            if ($time->lt(now()->startOfDay()) || $time->gt(now()->addDays($days)->endOfDay())) {
                continue;
            }

            $details = $entry['data']['instant']['details'] ?? [];
            $symbol = $entry['data']['next_1_hours']['summary']['symbol_code'] ?? 'cloudy';
            $humidity = $details['relative_humidity'] ?? 50;

            $hourly['time'][] = $time->format('Y-m-d\TH:i');
            $hourly['temperature_2m'][] = $details['air_temperature'] ?? 0;
            $hourly['relative_humidity_2m'][] = $humidity;
            $hourly['weather_code'][] = self::symbolToWeatherCode($symbol);
            $hourly['soil_temperature_6cm'][] = ($details['air_temperature'] ?? 10) - 2;
            $hourly['soil_moisture_3_9cm'][] = min(1.0, $humidity / 100 * 0.6);
        }

        return self::groupHourlyByDay(['hourly' => $hourly], 'met.no');
    }

    private static function groupHourlyByDay(array $data, string $source): array
    {
        $forecast = [];
        $times = $data['hourly']['time'] ?? [];

        foreach ($times as $i => $timeStr) {
            $date = Carbon::parse($timeStr);
            $dateKey = $date->format('Y-m-d');

            if (! isset($forecast[$dateKey])) {
                $forecast[$dateKey] = [
                    'date' => $dateKey,
                    'day_name' => $date->translatedFormat('l'),
                    'hours' => [],
                ];
            }

            $forecast[$dateKey]['hours'][$date->hour] = [
                'temperature' => $data['hourly']['temperature_2m'][$i] ?? 0,
                'humidity' => $data['hourly']['relative_humidity_2m'][$i] ?? 50,
                'weather_code' => $data['hourly']['weather_code'][$i] ?? 0,
                'soil_temp' => $data['hourly']['soil_temperature_6cm'][$i] ?? 0,
                'soil_moisture' => $data['hourly']['soil_moisture_3_9cm'][$i] ?? 0.5,
            ];
        }

        return array_values(array_map(function ($day) use ($source) {
            return [
                'date' => $day['date'],
                'day_name' => $day['day_name'],
                'hours' => $day['hours'],
                'source' => $source,
            ];
        }, $forecast));
    }

    /**
     * Архивная дневная погода (Open-Meteo Historical API) для прошедших дат.
     */
    public static function fetchHistoricalDaily(float $lat, float $lon, string $date): ?array
    {
        $ttl = (int) config('weather.cache_ttl_seconds', 3600) * 24;

        return WeatherCacheService::remember(
            WeatherCacheService::archiveKey($lat, $lon, $date),
            $ttl,
            fn () => self::fetchHistoricalDailyUncached($lat, $lon, $date)
        );
    }

    private static function fetchHistoricalDailyUncached(float $lat, float $lon, string $date): ?array
    {
        $timeout = (int) config('risk_archive.api.timeout', 45);
        $retries = (int) config('risk_archive.api.retries', 3);
        $retryDelay = (int) config('risk_archive.api.retry_delay_seconds', 3);

        for ($attempt = 1; $attempt <= $retries; $attempt++) {
            try {
                $response = Http::timeout($timeout)
                    ->connectTimeout(15)
                    ->withHeaders(['User-Agent' => self::userAgent()])
                    ->get('https://archive-api.open-meteo.com/v1/archive', [
                        'latitude' => round($lat, 4),
                        'longitude' => round($lon, 4),
                        'start_date' => $date,
                        'end_date' => $date,
                        'hourly' => 'temperature_2m,relative_humidity_2m,soil_temperature_6cm,soil_moisture_3_9cm',
                        'timezone' => config('risk_archive.timezone', 'Europe/Moscow'),
                    ]);

                if (! $response->successful()) {
                    Log::warning('Open-Meteo archive failed', [
                        'date' => $date,
                        'attempt' => $attempt,
                        'status' => $response->status(),
                    ]);

                    if ($attempt < $retries) {
                        sleep($retryDelay * $attempt);
                        continue;
                    }

                    return null;
                }

                $parsed = self::parseHistoricalHourlyResponse($response->json(), $date);

                if ($parsed) {
                    return $parsed;
                }

                if ($attempt < $retries) {
                    sleep($retryDelay * $attempt);
                }
            } catch (\Exception $e) {
                Log::warning('Open-Meteo archive error', [
                    'date' => $date,
                    'attempt' => $attempt,
                    'error' => $e->getMessage(),
                ]);

                if ($attempt < $retries) {
                    sleep($retryDelay * $attempt);
                    continue;
                }
            }
        }

        return null;
    }

    private static function parseHistoricalHourlyResponse(array $data, string $date): ?array
    {
        $parsed = self::parseDaytimeHourlyAverages($data, $date);

        if (! $parsed) {
            return null;
        }

        $parsed['source'] = 'open-meteo-archive';

        return $parsed;
    }

    private static function parseDaytimeHourlyAverages(array $data, string $date): ?array
    {
        $times = $data['hourly']['time'] ?? [];

        if (empty($times)) {
            return null;
        }

        $daytimeHours = config('risk_archive.daytime_hours', range(8, 20));
        $temps = [];
        $humids = [];
        $soilTemps = [];
        $soilMoists = [];

        foreach ($times as $index => $time) {
            $hour = (int) Carbon::parse($time)->format('G');

            if (! in_array($hour, $daytimeHours, true)) {
                continue;
            }

            if (isset($data['hourly']['temperature_2m'][$index])) {
                $temps[] = (float) $data['hourly']['temperature_2m'][$index];
            }
            if (isset($data['hourly']['relative_humidity_2m'][$index])) {
                $humids[] = (float) $data['hourly']['relative_humidity_2m'][$index];
            }
            if (isset($data['hourly']['soil_temperature_6cm'][$index])) {
                $soilTemps[] = (float) $data['hourly']['soil_temperature_6cm'][$index];
            }
            if (isset($data['hourly']['soil_moisture_3_9cm'][$index])) {
                $soilMoists[] = (float) $data['hourly']['soil_moisture_3_9cm'][$index];
            }
        }

        if (empty($temps)) {
            return null;
        }

        $avg = static fn (array $values): ?float => count($values)
            ? round(array_sum($values) / count($values), 2)
            : null;

        return [
            'temperature' => $avg($temps),
            'humidity' => (int) round($avg($humids) ?? 65),
            'soil_temperature' => $avg($soilTemps),
            'soil_moisture' => $avg($soilMoists),
            'date' => $date,
        ];
    }

    public static function fetchSharedForecastDaily(string $date): ?array
    {
        return WeatherGridService::getCityAverageWeather($date)
            ?? self::fetchSharedForecastDailyDirect($date);
    }

    private static function fetchSharedForecastDailyDirect(string $date): ?array
    {
        $lat = (float) config('risk_archive.forecast.moscow_lat', 55.751);
        $lon = (float) config('risk_archive.forecast.moscow_lon', 37.618);

        $daysUntil = Carbon::parse($date)->startOfDay()->diffInDays(now()->startOfDay()) + 1;
        $daysData = self::fetchForecastDays($lat, $lon, min(max($daysUntil, 2), 7));

        foreach ($daysData as $day) {
            if (($day['date'] ?? '') === $date) {
                $parsed = self::averageFromGroupedForecastDay($day);

                if ($parsed) {
                    return $parsed;
                }
            }
        }

        return self::fetchForecastDailyUncached($lat, $lon, $date);
    }

    /**
     * Прогнозная дневная погода на конкретную дату (Open-Meteo Forecast API).
     */
    public static function fetchForecastDaily(float $lat, float $lon, string $date): ?array
    {
        $ttl = (int) config('weather.forecast_cache_ttl_seconds', 10800);

        return WeatherCacheService::remember(
            WeatherCacheService::forecastKey($lat, $lon, $date),
            $ttl,
            fn () => self::fetchForecastDailyUncached($lat, $lon, $date)
        );
    }

    private static function fetchForecastDailyUncached(float $lat, float $lon, string $date): ?array
    {
        $timeout = (int) config('risk_archive.api.timeout', 45);
        $retries = (int) config('risk_archive.api.retries', 3);
        $retryDelay = (int) config('risk_archive.api.retry_delay_seconds', 3);

        for ($attempt = 1; $attempt <= $retries; $attempt++) {
            try {
                $response = Http::timeout($timeout)
                    ->connectTimeout(15)
                    ->withHeaders(['User-Agent' => self::userAgent()])
                    ->get('https://api.open-meteo.com/v1/forecast', [
                        'latitude' => round($lat, 4),
                        'longitude' => round($lon, 4),
                        'start_date' => $date,
                        'end_date' => $date,
                        'hourly' => 'temperature_2m,relative_humidity_2m,soil_temperature_6cm,soil_moisture_3_9cm',
                        'timezone' => config('risk_archive.timezone', 'Europe/Moscow'),
                    ]);

                if (! $response->successful()) {
                    if ($attempt < $retries) {
                        sleep($retryDelay * $attempt);
                        continue;
                    }

                    break;
                }

                $parsed = self::parseDaytimeHourlyAverages($response->json(), $date);

                if ($parsed) {
                    $parsed['source'] = 'open-meteo-forecast';

                    return $parsed;
                }

                if ($attempt < $retries) {
                    sleep($retryDelay * $attempt);
                }
            } catch (\Exception $e) {
                Log::warning('Open-Meteo forecast daily error', [
                    'date' => $date,
                    'attempt' => $attempt,
                    'error' => $e->getMessage(),
                ]);

                if ($attempt < $retries) {
                    sleep($retryDelay * $attempt);
                }
            }
        }

        return self::fetchForecastDailyFromMetNo($lat, $lon, $date);
    }

    private static function fetchForecastDailyFromMetNo(float $lat, float $lon, string $date): ?array
    {
        $days = Carbon::parse($date)->startOfDay()->diffInDays(now()->startOfDay()) + 1;
        $daysData = self::fetchForecastDays($lat, $lon, min(max($days, 2), 7));

        foreach ($daysData as $day) {
            if (($day['date'] ?? '') !== $date) {
                continue;
            }

            return self::averageFromGroupedForecastDay($day);
        }

        return null;
    }

    private static function averageFromGroupedForecastDay(array $day): ?array
    {
        $daytimeHours = config('risk_archive.daytime_hours', range(8, 20));
        $temps = [];
        $humids = [];
        $soilTemps = [];
        $soilMoists = [];

        foreach ($daytimeHours as $hour) {
            $h = $day['hours'][$hour] ?? null;

            if (! $h) {
                continue;
            }

            $temps[] = (float) ($h['temperature'] ?? 0);
            $humids[] = (float) ($h['humidity'] ?? 50);
            $soilTemps[] = (float) ($h['soil_temp'] ?? 0);
            $soilMoists[] = (float) ($h['soil_moisture'] ?? 0.5);
        }

        if (empty($temps)) {
            return null;
        }

        $avg = static fn (array $values): ?float => count($values)
            ? round(array_sum($values) / count($values), 2)
            : null;

        return [
            'temperature' => $avg($temps),
            'humidity' => (int) round($avg($humids) ?? 65),
            'soil_temperature' => $avg($soilTemps),
            'soil_moisture' => $avg($soilMoists),
            'source' => $day['source'] ?? 'open-meteo-forecast',
            'date' => $day['date'] ?? null,
        ];
    }

    private static function symbolToWeatherCode(string $symbol): int
    {
        $symbol = explode('_', $symbol)[0];

        return match ($symbol) {
            'clearsky' => 0,
            'fair' => 1,
            'partlycloudy' => 2,
            'cloudy' => 3,
            'rainshowers', 'rain' => 61,
            'heavyrain' => 65,
            'sleet', 'snow' => 71,
            'fog' => 45,
            'thunder' => 95,
            default => 3,
        };
    }
}
