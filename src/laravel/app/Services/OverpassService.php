<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OverpassService
{
    public static function query(string $overpassQl, ?int $cacheTtl = null): ?array
    {
        $cacheKey = 'overpass_'.md5($overpassQl);
        $ttl = $cacheTtl ?? (int) config('geodata.overpass.cache_ttl', 86400);

        return Cache::remember($cacheKey, $ttl, function () use ($overpassQl) {
            try {
                $response = Http::timeout((int) config('geodata.overpass.timeout', 20))
                    ->withHeaders(['User-Agent' => self::userAgent()])
                    ->asForm()
                    ->post(config('geodata.overpass.url'), ['data' => $overpassQl]);

                if (! $response->successful()) {
                    Log::warning('Overpass API error', ['status' => $response->status()]);

                    return null;
                }

                return $response->json();
            } catch (\Exception $e) {
                Log::error('Overpass API exception', ['error' => $e->getMessage()]);

                return null;
            }
        });
    }

    /**
     * Определить тип местности (park / forest / city) по pdf.md + Overpass is_in.
     */
    public static function classifyLocation(float $lat, float $lon): array
    {
        $cacheKey = 'location_type_'.round($lat, 4).'_'.round($lon, 4);
        $ttl = (int) config('geodata.overpass.cache_ttl', 86400);

        return Cache::remember($cacheKey, $ttl, function () use ($lat, $lon) {
            $query = <<<OVERPASS
[out:json][timeout:25];
is_in({$lat},{$lon})->.a;
(
  area.a[leisure~"park|garden|nature_reserve"];
  area.a[landuse~"forest|allotments|meadow|recreation_ground"];
  area.a[natural~"wood|scrub|grassland|heath"];
);
out tags;
OVERPASS;

            $data = self::query($query);

            if (! empty($data['elements'])) {
                $tags = $data['elements'][0]['tags'] ?? [];

                return [
                    'type' => 'nature',
                    'subtype' => self::resolveNatureSubtype($tags),
                    'name' => $tags['name:ru'] ?? $tags['name'] ?? 'Природная зона',
                    'leisure' => $tags['leisure'] ?? null,
                    'landuse' => $tags['landuse'] ?? null,
                    'natural' => $tags['natural'] ?? null,
                    'source' => 'overpass',
                ];
            }

            return [
                'type' => 'city',
                'subtype' => 'urban',
                'name' => 'Городская застройка',
                'source' => 'overpass',
            ];
        });
    }

    /**
     * Крупнейший парк в bbox района (для контрольных точек).
     */
    public static function findLargestParkInBbox(float $south, float $west, float $north, float $east): ?array
    {
        $query = <<<OVERPASS
[out:json][timeout:30];
(
  way["leisure"~"park|garden|nature_reserve"]({$south},{$west},{$north},{$east});
  relation["leisure"~"park|garden|nature_reserve"]({$south},{$west},{$north},{$east});
);
out center tags;
OVERPASS;

        $data = self::query($query, 604800);

        if (empty($data['elements'])) {
            return null;
        }

        $best = null;
        $bestScore = -1;

        foreach ($data['elements'] as $element) {
            $lat = $element['center']['lat'] ?? $element['lat'] ?? null;
            $lon = $element['center']['lon'] ?? $element['lon'] ?? null;

            if ($lat === null || $lon === null) {
                continue;
            }

            $tags = $element['tags'] ?? [];
            $score = 1;
            if (! empty($tags['name'])) {
                $score += 5;
            }
            if (($tags['leisure'] ?? '') === 'park') {
                $score += 3;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = [
                    'lat' => (float) $lat,
                    'lon' => (float) $lon,
                    'name' => $tags['name:ru'] ?? $tags['name'] ?? 'Парк',
                    'tags' => $tags,
                ];
            }
        }

        return $best;
    }

    private static function resolveNatureSubtype(array $tags): string
    {
        if (! empty($tags['leisure'])) {
            return match ($tags['leisure']) {
                'garden' => 'garden',
                'nature_reserve' => 'reserve',
                default => 'park',
            };
        }

        if (($tags['landuse'] ?? '') === 'allotments') {
            return 'allotments';
        }

        if (! empty($tags['landuse']) || ! empty($tags['natural'])) {
            return 'forest';
        }

        return 'park';
    }

    private static function userAgent(): string
    {
        $app = config('app.name', 'incident-map');
        $url = config('app.url', 'http://localhost');

        return "{$app}/1.0 ({$url}; overpass-client)";
    }
}
