<?php

namespace App\Services;

use App\Models\DistrictRisk;
use App\Services\RiskArchiveService;

class ParksMapService
{
    /**
     * GeoJSON точек парков с риском (nature-множитель) для слоя карты.
     */
    public static function buildGeoJson(?string $date = null): array
    {
        $date ??= now()->toDateString();
        $risksByDistrict = self::loadRisksByDistrict($date);

        $features = [];

        $largeGeodataMin = (int) config('geodata.large_park_geodata_min', 2000);

        foreach (MoscowParksCatalogService::getEntries() as $entry) {
            $districtName = GeodataService::normalizeDistrictName($entry['district'] ?? null);

            if (! $districtName) {
                continue;
            }

            $districtRisk = $risksByDistrict->get($districtName);

            if (! $districtRisk || $districtRisk->avg_temperature === null || $districtRisk->avg_humidity === null) {
                continue;
            }

            $district = $districtRisk->district;

            $riskData = PearsonRiskService::calculateRisk(
                (float) $districtRisk->avg_temperature,
                (float) $districtRisk->avg_humidity,
                'nature',
                (bool) $district->is_endemic,
                [
                    'soil_temperature' => $districtRisk->soil_temperature ?? null,
                    'soil_moisture' => $districtRisk->soil_moisture ?? null,
                ]
            );

            $risk = $riskData['risk'];

            $geodataLength = (int) ($entry['geodata_length'] ?? 0);
            $isPrimary = (bool) ($entry['is_primary'] ?? false);
            $isForcedSmall = (bool) ($entry['is_forced_small'] ?? false);

            $features[] = [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [(float) $entry['lon'], (float) $entry['lat']],
                ],
                'properties' => [
                    'park' => $entry['name'] ?? 'Парк',
                    'district' => $districtName,
                    'risk_score' => round($risk, 3),
                    'risk_level' => DistrictRisk::getLevel($risk),
                    'is_high_risk' => $risk >= 0.5,
                    'is_endemic' => (bool) $district->is_endemic,
                    'temperature' => $districtRisk->avg_temperature,
                    'humidity' => $districtRisk->avg_humidity,
                    'geodata_length' => $geodataLength,
                    'is_primary' => $isPrimary,
                    'is_forced_small' => $isForcedSmall,
                    'is_large' => ! $isForcedSmall && ($isPrimary || $geodataLength >= $largeGeodataMin),
                ],
            ];
        }

        usort($features, fn ($a, $b) => ($b['properties']['risk_score'] ?? 0) <=> ($a['properties']['risk_score'] ?? 0));

        return [
            'type' => 'FeatureCollection',
            'metadata' => [
                'large_geodata_min' => $largeGeodataMin,
            ],
            'features' => $features,
        ];
    }

    private static function loadRisksByDistrict(string $date)
    {
        return RiskArchiveService::getRisksForDate($date, false)
            ->keyBy(fn ($risk) => $risk->district->name);
    }
}
