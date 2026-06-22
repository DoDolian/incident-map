<?php

namespace App\Services;

use App\Models\District;

class MoscowParksService
{
    /** @var array<string, array{lat: float, lon: float, name: string}> */
    private static ?array $index = null;

    public static function getNaturePoint(District $district): ?array
    {
        $park = self::getIndexed()[$district->name] ?? null;

        if ($park) {
            return [
                'lat' => $park['lat'],
                'lon' => $park['lon'],
                'label' => $park['name'],
                'source' => 'config',
            ];
        }

        $bbox = GeodataService::getDistrictBbox($district);
        if ($bbox) {
            $overpassPark = OverpassService::findLargestParkInBbox(
                $bbox['south'],
                $bbox['west'],
                $bbox['north'],
                $bbox['east']
            );

            if ($overpassPark) {
                return [
                    'lat' => $overpassPark['lat'],
                    'lon' => $overpassPark['lon'],
                    'label' => $overpassPark['name'],
                    'source' => 'overpass',
                ];
            }
        }

        $center = GeodataService::getDistrictCentroid($district);
        if (! $center) {
            return null;
        }

        return [
            'lat' => $center['lat'] + 0.005,
            'lon' => $center['lon'] + 0.005,
            'label' => 'Центр района (смещение)',
            'source' => 'centroid_offset',
        ];
    }

    public static function getCityPoint(District $district): ?array
    {
        $center = GeodataService::getDistrictCentroid($district);

        if (! $center) {
            return null;
        }

        return [
            'lat' => $center['lat'],
            'lon' => $center['lon'],
            'label' => 'Центр района',
            'source' => 'centroid',
        ];
    }

    private static function getIndexed(): array
    {
        if (self::$index !== null) {
            return self::$index;
        }

        self::$index = [];

        foreach (MoscowParksCatalogService::getPrimaryByDistrict() as $district => $entry) {
            self::$index[$district] = [
                'lat' => (float) $entry['lat'],
                'lon' => (float) $entry['lon'],
                'name' => $entry['name'] ?? 'Парк',
            ];
        }

        return self::$index;
    }
}
