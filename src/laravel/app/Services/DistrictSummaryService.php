<?php

namespace App\Services;

use App\Models\District;
use App\Models\DistrictRisk;

class DistrictSummaryService
{
    public static function build(District $district): array
    {
        $today = now()->toDateString();
        $risk = DistrictRisk::where('district_id', $district->id)
            ->where('date', $today)
            ->first();

        $riskScore = $risk?->risk_score ?? 0;
        $diseases = self::parseEndemicDiseases($district->endemic_diseases);
        $nearestPark = self::findNearestPark($district);

        return [
            'district_id' => $district->id,
            'name' => $district->name,
            'risk_score' => round($riskScore, 3),
            'risk_percent' => round($riskScore * 100, 1),
            'risk_level' => $risk?->risk_level ?? DistrictRisk::getLevel($riskScore),
            'risk_level_label' => self::riskLevelLabel($riskScore),
            'is_endemic' => (bool) $district->is_endemic,
            'endemic_diseases' => $diseases,
            'endemic_disease_labels' => self::diseaseLabels($diseases),
            'temperature' => $risk?->avg_temperature,
            'humidity' => $risk?->avg_humidity,
            'nearest_park' => $nearestPark,
            'date' => $today,
        ];
    }

    /**
     * @return list<string>
     */
    public static function parseEndemicDiseases(mixed $diseases): array
    {
        if (is_string($diseases)) {
            $diseases = array_filter(array_map('trim', explode(',', $diseases)));
        }

        if (! is_array($diseases)) {
            return [];
        }

        return array_values($diseases);
    }

    /**
     * @param  list<string>  $diseases
     * @return list<string>
     */
    public static function diseaseLabels(array $diseases): array
    {
        $labels = [
            'encephalitis' => "\u{042D}\u{043D}\u{0446}\u{0435}\u{0444}\u{0430}\u{043B}\u{0438}\u{0442}",
            'borreliosis' => 'Боррелиоз',
        ];

        return array_values(array_filter(array_map(
            fn (string $code) => $labels[$code] ?? $code,
            $diseases
        )));
    }

    public static function riskLevelLabel(float $score): string
    {
        if ($score >= 0.8) {
            return 'Критический';
        }
        if ($score >= 0.5) {
            return 'Высокий';
        }
        if ($score >= 0.2) {
            return 'Умеренный';
        }

        return 'Низкий';
    }

    public static function findNearestPark(District $district): ?array
    {
        $centroid = GeodataService::getDistrictCentroid($district);
        if (! $centroid) {
            return null;
        }

        $nearest = null;
        $minDistance = PHP_FLOAT_MAX;

        foreach (MoscowParksCatalogService::getEntries() as $entry) {
            $parkLat = (float) ($entry['lat'] ?? 0);
            $parkLon = (float) ($entry['lon'] ?? 0);

            if (! $parkLat || ! $parkLon) {
                continue;
            }

            $distance = self::haversineMeters(
                $centroid['lat'],
                $centroid['lon'],
                $parkLat,
                $parkLon
            );

            if ($distance < $minDistance) {
                $minDistance = $distance;
                $nearest = [
                    'name' => $entry['name'] ?? 'Парк',
                    'district' => GeodataService::normalizeDistrictName($entry['district'] ?? null),
                    'lat' => $parkLat,
                    'lon' => $parkLon,
                    'distance_km' => round($distance / 1000, 1),
                ];
            }
        }

        return $nearest;
    }

    public static function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * $earthRadius * asin(min(1, sqrt($a)));
    }
}
