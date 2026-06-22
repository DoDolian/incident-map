<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class TickRiskForecastService
{
    public static function getForecast(float $lat, float $lon, int $days = 7): array
    {
        $daysData = WeatherService::fetchForecastDays($lat, $lon, $days);

        if (empty($daysData)) {
            return self::emptyForecastRange($days);
        }

        $forecast = [];

        foreach (array_slice($daysData, 0, $days) as $day) {
            $forecast[] = self::processDayData($day);
        }

        while (count($forecast) < $days) {
            $forecast[] = self::emptyForecast(Carbon::now()->addDays(count($forecast)));
        }

        return $forecast;
    }

    private static function emptyForecastRange(int $days): array
    {
        $forecast = [];
        for ($i = 0; $i < $days; $i++) {
            $forecast[] = self::emptyForecast(Carbon::now()->addDays($i));
        }

        return $forecast;
    }

    private static function emptyForecast(Carbon $date): array
    {
        $risks = [];
        for ($hour = 0; $hour <= 23; $hour++) {
            $risks[] = ['hour' => $hour, 'risk' => 0];
        }

        return [
            'date' => $date->format('Y-m-d'),
            'day_name' => $date->translatedFormat('l'),
            'risks' => $risks,
            'max_risk' => 0,
        ];
    }

    private static function processDayData(array $day): array
    {
        $risks = [];
        $maxRisk = 0;
        $date = Carbon::parse($day['date']);

        for ($hour = 0; $hour <= 23; $hour++) {
            $h = $day['hours'][$hour] ?? null;

            if (! $h) {
                $risks[] = ['hour' => $hour, 'risk' => 0];
                continue;
            }

            $risk = TickService::calculateTickActivity(
                $h['temperature'],
                $h['humidity'],
                $h['weather_code'],
                $h['soil_temp'],
                $h['soil_moisture']
            );

            $riskPct = round($risk * 100, 0);
            $risks[] = ['hour' => $hour, 'risk' => $riskPct];
            $maxRisk = max($maxRisk, $riskPct);
        }

        return [
            'date' => $day['date'],
            'day_name' => $day['day_name'] ?? $date->translatedFormat('l'),
            'risks' => $risks,
            'max_risk' => $maxRisk,
        ];
    }
}
