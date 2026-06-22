<?php

namespace App\Services;

class WeatherGridService
{
    /**
     * @return list<array{id: string, name: string, lat: float, lon: float}>
     */
    public static function getActiveAnchors(): array
    {
        $core = config('weather_grid.core', config('weather_grid.anchors', []));
        $pointCount = (int) config('weather_grid.point_count', 7);

        if ($pointCount >= 21) {
            return array_merge($core, config('weather_grid.extended', []));
        }

        return $core;
    }

    /**
     * @return array{loaded: int, configured: int, sufficient: bool, ratio: float, message: string}
     */
    public static function evaluateGridCoverage(array $grid): array
    {
        $configured = count(self::getActiveAnchors());
        $loaded = count($grid);
        $ratio = $configured > 0 ? $loaded / $configured : 0.0;
        $minRatio = (float) config('weather_grid.min_coverage_ratio', 0.5);
        $minAbsolute = (int) config('weather_grid.min_points_absolute', 3);
        $required = max($minAbsolute, (int) ceil($configured * $minRatio));
        $sufficient = $loaded >= $required;

        return [
            'loaded' => $loaded,
            'configured' => $configured,
            'required' => $required,
            'sufficient' => $sufficient,
            'ratio' => round($ratio, 2),
            'message' => $sufficient
                ? "Сетка: {$loaded}/{$configured} точек"
                : "Недостаточно точек сетки: {$loaded}/{$configured} (нужно ≥{$required})",
        ];
    }

    /**
     * Текущая погода по сетке (для расчёта «сегодня»).
     *
     * @return array<string, array>
     */
    public static function loadLiveGrid(): array
    {
        $grid = [];

        foreach (self::getActiveAnchors() as $anchor) {
            $lat = (float) $anchor['lat'];
            $lon = (float) $anchor['lon'];
            $id = $anchor['id'];

            $weather = WeatherService::fetchCurrent($lat, $lon);

            if ($weather) {
                $grid[$id] = array_merge($weather, [
                    'lat' => $lat,
                    'lon' => $lon,
                    'anchor' => $anchor['name'] ?? $id,
                ]);
            }
        }

        return $grid;
    }

    /**
     * @return array<string, array>
     */
    public static function loadGridForDate(string $date, string $kind = 'forecast'): array
    {
        if ($kind === 'live') {
            return self::loadLiveGrid();
        }

        $grid = [];

        foreach (self::getActiveAnchors() as $anchor) {
            $lat = (float) $anchor['lat'];
            $lon = (float) $anchor['lon'];
            $id = $anchor['id'];

            $weather = $kind === 'archive'
                ? WeatherService::fetchHistoricalDaily($lat, $lon, $date)
                : WeatherService::fetchForecastDaily($lat, $lon, $date);

            if ($weather) {
                $grid[$id] = array_merge($weather, [
                    'lat' => $lat,
                    'lon' => $lon,
                    'anchor' => $anchor['name'] ?? $id,
                ]);
            }
        }

        return $grid;
    }

    public static function getWeatherForPoint(
        float $lat,
        float $lon,
        string $date,
        string $kind = 'forecast',
        ?array $preloadedGrid = null
    ): ?array {
        $grid = $preloadedGrid ?? self::loadGridForDate($date, $kind);

        if ($grid === []) {
            return $kind === 'archive' || $kind === 'live'
                ? null
                : WeatherService::fetchSharedForecastDaily($date);
        }

        if (count($grid) === 1) {
            return reset($grid);
        }

        return self::interpolateFromGrid($lat, $lon, $grid, $kind);
    }

    public static function getCityAverageWeather(
        string $date,
        string $kind = 'forecast',
        ?array $preloadedGrid = null
    ): ?array {
        $grid = $preloadedGrid ?? self::loadGridForDate($date, $kind);

        if ($grid === []) {
            return $kind === 'archive' || $kind === 'live'
                ? null
                : WeatherService::fetchSharedForecastDaily($date);
        }

        $temps = [];
        $humids = [];
        $soilTemps = [];
        $soilMoists = [];
        $sources = [];

        foreach ($grid as $point) {
            $temps[] = (float) ($point['temperature'] ?? 0);
            $humids[] = (float) ($point['humidity'] ?? 50);
            if (isset($point['soil_temperature'])) {
                $soilTemps[] = (float) $point['soil_temperature'];
            }
            if (isset($point['soil_moisture'])) {
                $soilMoists[] = (float) $point['soil_moisture'];
            }
            $sources[] = $point['source'] ?? 'unknown';
        }

        $avg = static fn (array $values): ?float => count($values)
            ? round(array_sum($values) / count($values), 2)
            : null;

        $prefix = $kind === 'archive' ? 'grid-archive' : 'grid';

        return [
            'temperature' => $avg($temps),
            'humidity' => (int) round($avg($humids) ?? 65),
            'soil_temperature' => $avg($soilTemps),
            'soil_moisture' => $avg($soilMoists),
            'source' => "{$prefix}:".implode('+', array_unique($sources)),
            'date' => $date,
            'grid_points' => count($grid),
        ];
    }

    /**
     * @param  array<string, array>  $grid
     */
    public static function interpolateFromGrid(
        float $lat,
        float $lon,
        array $grid,
        string $kind = 'forecast'
    ): ?array {
        $weightSum = 0.0;
        $temp = 0.0;
        $humid = 0.0;
        $soilT = 0.0;
        $soilM = 0.0;
        $soilTCount = 0;
        $soilMCount = 0;
        $sources = [];

        foreach ($grid as $point) {
            $dist = self::haversineKm($lat, $lon, (float) $point['lat'], (float) $point['lon']);
            $weight = 1.0 / max($dist, 0.5);
            $weightSum += $weight;

            $temp += ($point['temperature'] ?? 0) * $weight;
            $humid += ($point['humidity'] ?? 50) * $weight;

            if (isset($point['soil_temperature'])) {
                $soilT += $point['soil_temperature'] * $weight;
                $soilTCount += $weight;
            }
            if (isset($point['soil_moisture'])) {
                $soilM += $point['soil_moisture'] * $weight;
                $soilMCount += $weight;
            }

            $sources[] = $point['source'] ?? 'unknown';
        }

        if ($weightSum <= 0) {
            return null;
        }

        $prefix = $kind === 'archive' ? 'grid-idw-archive' : 'grid-idw';

        return [
            'temperature' => round($temp / $weightSum, 2),
            'humidity' => (int) round($humid / $weightSum),
            'soil_temperature' => $soilTCount > 0 ? round($soilT / $soilTCount, 2) : null,
            'soil_moisture' => $soilMCount > 0 ? round($soilM / $soilMCount, 3) : null,
            'source' => "{$prefix}:".implode('+', array_unique($sources)),
            'date' => reset($grid)['date'] ?? null,
            'grid_points' => count($grid),
        ];
    }

    private static function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
