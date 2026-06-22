<?php

namespace App\Services;

use RuntimeException;

class MoscowParksCatalogService
{
    /** @var array<int, array<string, mixed>>|null */
    private static ?array $entries = null;

    public static function csvPath(): string
    {
        return config('geodata.moscow_parks_csv');
    }

    public static function geoJsonPath(): string
    {
        return config('geodata.moscow_parks_geojson');
    }

    public static function isAvailable(): bool
    {
        return is_file(self::geoJsonPath());
    }

    /**
     * @return array{imported: int, skipped: int, unresolved: int, path: string}
     */
    public static function importFromCsv(?string $csvPath = null): array
    {
        $csvPath ??= self::csvPath();

        if (! is_file($csvPath)) {
            throw new RuntimeException("CSV не найден: {$csvPath}");
        }

        $handle = fopen($csvPath, 'r');
        if ($handle === false) {
            throw new RuntimeException("Не удалось открыть CSV: {$csvPath}");
        }

        $imported = 0;
        $skipped = 0;
        $excluded = 0;
        $smallParks = 0;
        $unresolved = 0;
        $features = [];
        $primaryByDistrict = [];

        while (($row = fgetcsv($handle, 0, ';')) !== false) {
            if (count($row) < 29) {
                $skipped++;

                continue;
            }

            $catalogId = trim($row[0], " \t\n\r\0\x0B\"");
            if ($catalogId === '' || $catalogId === 'ID' || $catalogId === 'Код') {
                continue;
            }

            $globalId = trim($row[26] ?? '', " \t\n\r\0\x0B\"");
            $parkId = $globalId !== '' ? $globalId : $catalogId;

            $name = trim($row[1], " \t\n\r\0\x0B\"");
            if (self::isPermanentlyExcludedParkName($name)) {
                $excluded++;

                continue;
            }

            $isForcedSmall = self::isSmallParkName($name);
            if ($isForcedSmall) {
                $smallParks++;
            }

            $adminOkrug = trim($row[2], " \t\n\r\0\x0B\"");
            $csvDistrict = trim($row[3], " \t\n\r\0\x0B\"");
            $geodataRaw = $row[27] ?? '';
            $centroidRaw = $row[28] ?? '';

            $coords = self::parseCentroid($centroidRaw);
            if (! $coords) {
                $skipped++;

                continue;
            }

            [$lon, $lat] = $coords;
            $district = self::resolveDistrictName($lat, $lon)
                ?? GeodataService::normalizeDistrictName($csvDistrict);

            if (! $district) {
                $unresolved++;
                $skipped++;

                continue;
            }

            $geodataLength = strlen($geodataRaw);
            if (! $isForcedSmall) {
                $isPrimaryCandidate = ! isset($primaryByDistrict[$district])
                    || $geodataLength > ($primaryByDistrict[$district]['geodata_length'] ?? 0);

                if ($isPrimaryCandidate) {
                    $primaryByDistrict[$district] = [
                        'id' => $parkId,
                        'geodata_length' => $geodataLength,
                    ];
                }
            }

            $features[] = [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [$lon, $lat],
                ],
                'properties' => [
                    'id' => $parkId,
                    'catalog_id' => $catalogId,
                    'name' => $name ?: 'Парк',
                    'district' => $district,
                    'csv_district' => $csvDistrict,
                    'admin_okrug' => $adminOkrug,
                    'geodata_length' => $geodataLength,
                    'is_forced_small' => $isForcedSmall,
                    'is_primary' => false,
                ],
            ];

            $imported++;
        }

        fclose($handle);

        $primaryIds = collect($primaryByDistrict)->pluck('id')->flip()->all();

        foreach ($features as &$feature) {
            $featureId = $feature['properties']['id'] ?? null;
            $feature['properties']['is_primary'] = ! ($feature['properties']['is_forced_small'] ?? false)
                && isset($primaryIds[$featureId]);
        }
        unset($feature);

        $geoJson = [
            'type' => 'FeatureCollection',
            'metadata' => [
                'source' => 'data.mos.ru dataset 1465 (Парковые территории)',
                'csv_path' => basename($csvPath),
                'imported_at' => now()->toIso8601String(),
                'count' => count($features),
            ],
            'features' => $features,
        ];

        $target = self::geoJsonPath();
        $dir = dirname($target);
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("Не удалось создать каталог: {$dir}");
        }

        file_put_contents(
            $target,
            json_encode($geoJson, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );

        self::$entries = null;

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'excluded' => $excluded,
            'small_parks' => $smallParks,
            'unresolved' => $unresolved,
            'path' => $target,
        ];
    }

    public static function isPermanentlyExcludedParkName(?string $name): bool
    {
        return self::matchesParkRules(
            $name,
            [],
            config('moscow_parks_excluded.permanent.patterns', [])
        );
    }

    public static function isSmallParkName(?string $name): bool
    {
        return self::matchesParkRules(
            $name,
            config('moscow_parks_excluded.small.exact', []),
            config('moscow_parks_excluded.small.patterns', [])
        );
    }

    /** @deprecated use isPermanentlyExcludedParkName() */
    public static function isExcludedParkName(?string $name): bool
    {
        return self::isPermanentlyExcludedParkName($name);
    }

    private static function matchesParkRules(?string $name, array $exact, array $patterns): bool
    {
        if (! $name) {
            return false;
        }

        $normalized = self::normalizeParkName($name);

        foreach ($exact as $ruleName) {
            if ($normalized === self::normalizeParkName($ruleName)) {
                return true;
            }
        }

        foreach ($patterns as $pattern) {
            if (@preg_match($pattern, $name) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function normalizeParkName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = preg_replace('/\s+/u', ' ', $name);

        return $name ?? '';
    }

    /**
     * @return array<int, array{district: string, name: string, lat: float, lon: float, id: string, is_primary: bool}>
     */
    public static function getEntries(bool $primaryOnly = false): array
    {
        if (self::$entries === null) {
            self::$entries = self::loadEntriesFromSource();
        }

        if (! $primaryOnly) {
            return self::$entries;
        }

        return array_values(array_filter(
            self::$entries,
            fn (array $entry) => (bool) ($entry['is_primary'] ?? false)
        ));
    }

    /**
     * @return array<string, array{district: string, name: string, lat: float, lon: float, id: string, is_primary: bool}>
     */
    public static function getPrimaryByDistrict(): array
    {
        $indexed = [];

        foreach (self::getEntries(true) as $entry) {
            $indexed[$entry['district']] = $entry;
        }

        return $indexed;
    }

    /**
     * @return array<int, array{district: string, name: string, lat: float, lon: float, id: string, is_primary: bool}>
     */
    private static function loadEntriesFromSource(): array
    {
        if (self::isAvailable()) {
            $geoJson = json_decode(file_get_contents(self::geoJsonPath()), true);
            $entries = [];

            foreach ($geoJson['features'] ?? [] as $feature) {
                $props = $feature['properties'] ?? [];
                $coords = $feature['geometry']['coordinates'] ?? null;
                $district = GeodataService::normalizeDistrictName($props['district'] ?? null);

                if (! $district || ! is_array($coords) || count($coords) < 2) {
                    continue;
                }

                $parkName = $props['name'] ?? 'Парк';

                $entries[] = [
                    'district' => $district,
                    'name' => $parkName,
                    'lat' => (float) $coords[1],
                    'lon' => (float) $coords[0],
                    'id' => (string) ($props['id'] ?? ''),
                    'is_primary' => (bool) ($props['is_primary'] ?? false),
                    'geodata_length' => (int) ($props['geodata_length'] ?? 0),
                    'is_forced_small' => (bool) ($props['is_forced_small'] ?? false),
                ];
            }

            if ($entries !== []) {
                return $entries;
            }
        }

        return collect(config('moscow_parks', []))
            ->map(function (array $entry) {
                $district = GeodataService::normalizeDistrictName($entry['district'] ?? null);
                if (! $district) {
                    return null;
                }

                return [
                    'district' => $district,
                    'name' => $entry['name'] ?? 'Парк',
                    'lat' => (float) ($entry['lat'] ?? 0),
                    'lon' => (float) ($entry['lon'] ?? 0),
                    'id' => '',
                    'is_primary' => true,
                    'geodata_length' => 0,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private static function parseCentroid(string $raw): ?array
    {
        if (! preg_match('/coordinates=\[([\d.+-]+),\s*([\d.+-]+)\]/', $raw, $matches)) {
            return null;
        }

        $lon = (float) $matches[1];
        $lat = (float) $matches[2];

        if ($lat < 54 || $lat > 57 || $lon < 35 || $lon > 40) {
            return null;
        }

        return [$lon, $lat];
    }

    private static function resolveDistrictName(float $lat, float $lon): ?string
    {
        $geoJson = GeodataService::loadLocalGeoJson();
        if (! $geoJson) {
            return null;
        }

        foreach ($geoJson['features'] as $feature) {
            $geometry = $feature['geometry'] ?? null;
            if (! $geometry) {
                continue;
            }

            if (! GeodataService::pointInGeometry($lon, $lat, $geometry)) {
                continue;
            }

            return GeodataService::normalizeDistrictName(
                $feature['properties']['NAME'] ?? $feature['properties']['name'] ?? null
            );
        }

        return null;
    }
}
