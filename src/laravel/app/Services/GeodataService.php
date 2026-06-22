<?php

namespace App\Services;

use App\Models\District;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GeodataService
{
    public static function downloadMunicipalGeoJson(bool $force = false): ?array
    {
        $localPath = config('geodata.local_paths.municipal');

        if (! $force && file_exists($localPath)) {
            $content = file_get_contents($localPath);
            $decoded = json_decode($content, true);
            if ($decoded && ! empty($decoded['features'])) {
                return $decoded;
            }
        }

        $url = config('geodata.moscow_municipal_geojson_url');

        try {
            $response = Http::timeout(60)
                ->withHeaders(['User-Agent' => config('app.name', 'incident-map').'/1.0'])
                ->get($url);

            if (! $response->successful()) {
                Log::error('Geodata download failed', ['url' => $url, 'status' => $response->status()]);

                return null;
            }

            $geoJson = $response->json();
            self::saveGeoJson($localPath, $geoJson);

            return $geoJson;
        } catch (\Exception $e) {
            Log::error('Geodata download exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public static function downloadAdminOkrugGeoJson(bool $force = false): ?array
    {
        $localPath = config('geodata.local_paths.admin_okrug');

        if (! $force && file_exists($localPath)) {
            return json_decode(file_get_contents($localPath), true);
        }

        $url = config('geodata.moscow_admin_okrug_geojson_url');

        try {
            $response = Http::timeout(60)->get($url);
            if (! $response->successful()) {
                return null;
            }

            $geoJson = $response->json();
            self::saveGeoJson($localPath, $geoJson);

            return $geoJson;
        } catch (\Exception $e) {
            return null;
        }
    }

    public static function syncDistrictsFromGeoJson(?array $geoJson = null): array
    {
        $geoJson ??= self::downloadMunicipalGeoJson();

        if (! $geoJson || empty($geoJson['features'])) {
            return ['synced' => 0, 'errors' => 1, 'message' => 'GeoJSON пуст'];
        }

        $stats = ['synced' => 0, 'created' => 0, 'updated' => 0, 'errors' => 0];

        foreach ($geoJson['features'] as $feature) {
            try {
                $props = $feature['properties'] ?? [];
                $name = self::normalizeDistrictName($props['NAME'] ?? $props['name'] ?? null);

                if (! $name) {
                    continue;
                }

                $existing = District::where('name', $name)->first();
                $code = $props['OKTMO'] ?? $props['OKATO'] ?? null;
                $endemicConfig = config('endemic_districts.'.$name);

                $district = District::updateOrCreate(
                    ['name' => $name],
                    [
                        'code' => $code,
                        'population' => $existing?->population,
                        'is_endemic' => $endemicConfig ? true : ($existing?->is_endemic ?? false),
                        'endemic_diseases' => $endemicConfig ?? $existing?->endemic_diseases,
                    ]
                );

                if ($district->wasRecentlyCreated) {
                    $stats['created']++;
                } else {
                    $stats['updated']++;
                }

                self::storeDistrictGeometry($district, $feature['geometry'] ?? null);
                $stats['synced']++;
            } catch (\Exception $e) {
                $stats['errors']++;
                Log::warning('District sync error', [
                    'name' => $props['NAME'] ?? '?',
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $stats;
    }

    public static function findDistrictByCoordinates(float $lat, float $lon): ?District
    {
        $resolved = self::resolveDistrictAtPoint($lat, $lon);

        if (! $resolved || ! $resolved['id']) {
            return null;
        }

        return District::find($resolved['id']);
    }

    /**
     * Район по координатам: spatial DB (MySQL/PostGIS) или GIS-Lab GeoJSON.
     */
    public static function resolveDistrictAtPoint(float $lat, float $lon): ?array
    {
        $district = self::findDistrictBySpatialQuery($lat, $lon);

        if ($district) {
            return self::districtToResolvedArray($district, 'spatial-db');
        }

        return self::resolveDistrictInGeoJson($lat, $lon);
    }

    /**
     * Инциденты в радиусе (метры) — MySQL ST_Distance_Sphere / PostGIS ST_DWithin.
     */
    public static function findIncidentsWithinRadius(float $lat, float $lon, float $radiusMeters = 500)
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            return \App\Models\Incident::query()
                ->whereRaw(
                    'ST_Distance_Sphere(location, ST_SRID(POINT(?, ?), 4326)) <= ?',
                    [$lon, $lat, $radiusMeters]
                )
                ->get();
        }

        if ($driver === 'pgsql') {
            return \App\Models\Incident::query()
                ->whereRaw(
                    'ST_DWithin(location::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                    [$lon, $lat, $radiusMeters]
                )
                ->get();
        }

        return collect();
    }

    public static function findDistrictBySpatialQuery(float $lat, float $lon): ?District
    {
        $driver = DB::connection()->getDriverName();

        try {
            if ($driver === 'pgsql') {
                return District::whereNotNull('geom')
                    ->whereRaw(
                        'ST_Contains(geom::geometry, ST_SetSRID(ST_MakePoint(?, ?), 4326))',
                        [$lon, $lat]
                    )
                    ->first();
            }

            if ($driver === 'mysql') {
                return District::whereNotNull('geom')
                    ->whereRaw(
                        'ST_Contains(geom, ST_SRID(POINT(?, ?), 4326))',
                        [$lon, $lat]
                    )
                    ->first();
            }
        } catch (\Exception $e) {
            Log::debug('Spatial district lookup failed', [
                'driver' => $driver,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    public static function isWithinMoscowBounds(float $lat, float $lon): bool
    {
        return $lat >= 55.0 && $lat <= 56.1 && $lon >= 36.7 && $lon <= 38.1;
    }

    public static function matchDistrictByName(?string $rawName): ?District
    {
        $normalized = self::normalizeDistrictName($rawName);

        if (! $normalized) {
            return null;
        }

        $exact = District::where('name', $normalized)->first();

        if ($exact) {
            return $exact;
        }

        $normalizedLower = mb_strtolower($normalized);

        foreach (District::all() as $district) {
            $districtLower = mb_strtolower($district->name);

            if ($districtLower === $normalizedLower) {
                return $district;
            }

            if (mb_strpos($normalizedLower, $districtLower) !== false
                || mb_strpos($districtLower, $normalizedLower) !== false) {
                return $district;
            }
        }

        return null;
    }

    public static function findDistrictInGeoJson(float $lat, float $lon): ?District
    {
        $resolved = self::resolveDistrictInGeoJson($lat, $lon);

        if (! $resolved || ! $resolved['id']) {
            return null;
        }

        return District::find($resolved['id']);
    }

    private static function resolveDistrictInGeoJson(float $lat, float $lon): ?array
    {
        $geoJson = self::loadLocalGeoJson();

        if (! $geoJson) {
            return null;
        }

        foreach ($geoJson['features'] as $feature) {
            $geometry = $feature['geometry'] ?? null;
            if (! $geometry) {
                continue;
            }

            if (self::pointInGeometry($lon, $lat, $geometry)) {
                $props = $feature['properties'] ?? [];
                $name = self::normalizeDistrictName($props['NAME'] ?? $props['name'] ?? null);

                if (! $name) {
                    continue;
                }

                $district = District::where('name', $name)->first();

                return [
                    'name' => $name,
                    'id' => $district?->id,
                    'code' => $district?->code ?? ($props['OKTMO'] ?? null),
                    'is_endemic' => $district?->is_endemic ?? false,
                    'admin_okrug' => $props['NAME_AO'] ?? null,
                    'type_mo' => $props['TYPE_MO'] ?? null,
                    'source' => 'geodata',
                ];
            }
        }

        return null;
    }

    private static function districtToResolvedArray(District $district, string $source): array
    {
        return [
            'name' => $district->name,
            'id' => $district->id,
            'code' => $district->code,
            'is_endemic' => $district->is_endemic,
            'admin_okrug' => null,
            'type_mo' => null,
            'source' => $source,
        ];
    }

    public static function getDistrictCentroid(District $district): ?array
    {
        if (self::isPostgis() && $district->geom) {
            try {
                $result = DB::selectOne(
                    'SELECT ST_Y(ST_Centroid(geom::geometry)) AS lat, ST_X(ST_Centroid(geom::geometry)) AS lon FROM districts WHERE id = ?',
                    [$district->id]
                );

                if ($result) {
                    return ['lat' => (float) $result->lat, 'lon' => (float) $result->lon];
                }
            } catch (\Exception $e) {
                // fallback below
            }
        }

        if (! self::isPostgis() && $district->geom) {
            try {
                $result = DB::selectOne(
                    'SELECT ST_Y(ST_Centroid(geom)) AS lat, ST_X(ST_Centroid(geom)) AS lon FROM districts WHERE id = ?',
                    [$district->id]
                );

                if ($result) {
                    return ['lat' => (float) $result->lat, 'lon' => (float) $result->lon];
                }
            } catch (\Exception $e) {
                // fallback below
            }
        }

        $geoJson = self::loadLocalGeoJson();
        if (! $geoJson) {
            return null;
        }

        foreach ($geoJson['features'] as $feature) {
            $name = self::normalizeDistrictName(
                $feature['properties']['NAME'] ?? $feature['properties']['name'] ?? null
            );

            if ($name === $district->name && ! empty($feature['geometry'])) {
                return self::centroidOfGeometry($feature['geometry']);
            }
        }

        return null;
    }

    public static function getDistrictBbox(District $district): ?array
    {
        $geoJson = self::loadLocalGeoJson();
        if (! $geoJson) {
            return null;
        }

        foreach ($geoJson['features'] as $feature) {
            $name = self::normalizeDistrictName(
                $feature['properties']['NAME'] ?? $feature['properties']['name'] ?? null
            );

            if ($name === $district->name && ! empty($feature['geometry'])) {
                return self::bboxOfGeometry($feature['geometry']);
            }
        }

        return null;
    }

    public static function loadLocalGeoJson(): ?array
    {
        $path = config('geodata.local_paths.municipal');

        if (! file_exists($path)) {
            return self::downloadMunicipalGeoJson();
        }

        return json_decode(file_get_contents($path), true);
    }

    public static function normalizeDistrictName(?string $name): ?string
    {
        if (! $name) {
            return null;
        }

        $name = trim($name);
        $name = preg_replace('/^(район|муниципальный округ|городской округ|поселение)\s+/iu', '', $name);
        $name = preg_replace('/\s+(район|муниципальный округ)$/iu', '', $name);

        return trim($name) ?: null;
    }

    public static function enrichGeoJsonWithRisks(array $geoJson, $risksByName): array
    {
        foreach ($geoJson['features'] as &$feature) {
            $rawName = $feature['properties']['NAME'] ?? $feature['properties']['name'] ?? null;
            $name = self::normalizeDistrictName($rawName);

            $feature['properties']['name'] = $name;
            $feature['properties']['name_ao'] = $feature['properties']['NAME_AO'] ?? null;
            $feature['properties']['type_mo'] = $feature['properties']['TYPE_MO'] ?? null;

            if ($name && $risksByName->has($name)) {
                $risk = $risksByName[$name];
                $feature['properties']['district_id'] = $risk['district_id'] ?? null;
                $feature['properties']['risk_score'] = $risk['risk_score'] ?? 0;
                $feature['properties']['risk_level'] = $risk['risk_level'] ?? 'low';
                $feature['properties']['is_endemic'] = $risk['is_endemic'] ?? false;
                $feature['properties']['temperature'] = $risk['temperature'] ?? null;
                $feature['properties']['humidity'] = $risk['humidity'] ?? null;
                $feature['properties']['delta'] = $risk['delta'] ?? null;
            } else {
                $feature['properties']['risk_score'] = 0;
                $feature['properties']['risk_level'] = 'low';
            }
        }

        return $geoJson;
    }

    private static function storeDistrictGeometry(District $district, ?array $geometry): void
    {
        if (! $geometry) {
            return;
        }

        $geoJsonGeometry = json_encode($geometry, JSON_UNESCAPED_UNICODE);

        try {
            if (self::isPostgis()) {
                DB::statement(
                    'UPDATE districts SET geom = ST_GeomFromGeoJSON(?)::geography WHERE id = ?',
                    [$geoJsonGeometry, $district->id]
                );
            } else {
                DB::statement(
                    'UPDATE districts SET geom = ST_GeomFromGeoJSON(?) WHERE id = ?',
                    [$geoJsonGeometry, $district->id]
                );
            }
        } catch (\Exception $e) {
            Log::debug('Geom storage skipped (GeoJSON lookup still works)', [
                'district' => $district->name,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private static function isPostgis(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    private static function saveGeoJson(string $path, array $geoJson): void
    {
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($path, json_encode($geoJson, JSON_UNESCAPED_UNICODE));
    }

    public static function pointInGeometry(float $lon, float $lat, array $geometry): bool
    {
        return match ($geometry['type'] ?? '') {
            'Polygon' => self::pointInPolygon($lon, $lat, $geometry['coordinates'][0] ?? []),
            'MultiPolygon' => collect($geometry['coordinates'] ?? [])
                ->contains(fn ($poly) => self::pointInPolygon($lon, $lat, $poly[0] ?? [])),
            default => false,
        };
    }

    private static function pointInPolygon(float $lon, float $lat, array $ring): bool
    {
        $inside = false;
        $n = count($ring);

        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            $xi = $ring[$i][0];
            $yi = $ring[$i][1];
            $xj = $ring[$j][0];
            $yj = $ring[$j][1];

            if ((($yi > $lat) !== ($yj > $lat))
                && ($lon < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private static function centroidOfGeometry(array $geometry): ?array
    {
        $coords = match ($geometry['type'] ?? '') {
            'Polygon' => $geometry['coordinates'][0] ?? [],
            'MultiPolygon' => $geometry['coordinates'][0][0] ?? [],
            default => [],
        };

        if (count($coords) < 3) {
            return null;
        }

        $sumLat = 0;
        $sumLon = 0;
        $count = 0;

        foreach ($coords as $point) {
            $sumLon += $point[0];
            $sumLat += $point[1];
            $count++;
        }

        return ['lat' => $sumLat / $count, 'lon' => $sumLon / $count];
    }

    private static function bboxOfGeometry(array $geometry): ?array
    {
        $coords = [];

        if (($geometry['type'] ?? '') === 'Polygon') {
            $coords = $geometry['coordinates'][0] ?? [];
        } elseif (($geometry['type'] ?? '') === 'MultiPolygon') {
            foreach ($geometry['coordinates'] as $poly) {
                $coords = array_merge($coords, $poly[0] ?? []);
            }
        }

        if (empty($coords)) {
            return null;
        }

        $lons = array_column($coords, 0);
        $lats = array_column($coords, 1);

        return [
            'south' => min($lats),
            'north' => max($lats),
            'west' => min($lons),
            'east' => max($lons),
        ];
    }
}
