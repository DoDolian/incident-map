<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LocationClassifier
{
    /**
     * Определить тип локации (Overpass is_in, pdf.md).
     */
    public static function classify(float $lat, float $lon): array
    {
        return OverpassService::classifyLocation($lat, $lon);
    }

    /**
     * Район по координатам: PostGIS/GIS-Lab → Nominatim.
     */
    public static function getDistrict(float $lat, float $lon): ?array
    {
        $district = GeodataService::resolveDistrictAtPoint($lat, $lon);

        if ($district) {
            return $district;
        }

        return self::getDistrictFromNominatim($lat, $lon);
    }

    /**
     * Человекочитаемый адрес по координатам (Nominatim).
     */
    public static function getAddressForPoint(float $lat, float $lon): ?string
    {
        $cacheKey = 'address_nominatim_'.round($lat, 4).'_'.round($lon, 4);
        $ttl = (int) config('geodata.nominatim.cache_ttl', 86400);

        return Cache::remember($cacheKey, $ttl, function () use ($lat, $lon) {
            $baseUrl = rtrim(config('geodata.nominatim.url'), '/');

            try {
                $response = Http::timeout(12)
                    ->withHeaders(['User-Agent' => config('app.name', 'incident-map').'/1.0'])
                    ->get("{$baseUrl}/reverse", [
                        'lat' => $lat,
                        'lon' => $lon,
                        'format' => 'geocodejson',
                        'addressdetails' => 1,
                        'accept-language' => 'ru',
                    ]);

                if (! $response->successful()) {
                    return null;
                }

                $geocoding = $response->json('features.0.properties.geocoding');

                if (! $geocoding) {
                    return null;
                }

                $address = $geocoding['address'] ?? null;

                if ($address) {
                    $displayAddress = collect([
                        $address['road'] ?? null,
                        $address['house_number'] ?? null,
                        $address['suburb'] ?? $address['city_district'] ?? $address['borough'] ?? null,
                        $address['city'] ?? $address['town'] ?? null,
                    ])->filter()->implode(', ');

                    if ($displayAddress !== '') {
                        return $displayAddress;
                    }
                }

                return $geocoding['label'] ?? null;
            } catch (\Exception $e) {
                Log::warning('Nominatim reverse address failed', ['error' => $e->getMessage()]);

                return null;
            }
        });
    }

    private static function getDistrictFromNominatim(float $lat, float $lon): ?array
    {
        $cacheKey = 'district_nominatim_'.round($lat, 4).'_'.round($lon, 4);
        $ttl = (int) config('geodata.nominatim.cache_ttl', 86400);

        return Cache::remember($cacheKey, $ttl, function () use ($lat, $lon) {
            $baseUrl = rtrim(config('geodata.nominatim.url'), '/');

            try {
                $response = Http::timeout(12)
                    ->withHeaders(['User-Agent' => config('app.name', 'incident-map').'/1.0'])
                    ->get("{$baseUrl}/reverse", [
                        'lat' => $lat,
                        'lon' => $lon,
                        'format' => 'geocodejson',
                        'addressdetails' => 1,
                        'accept-language' => 'ru',
                    ]);

                if (! $response->successful()) {
                    return null;
                }

                $data = $response->json();
                $address = $data['features'][0]['properties']['geocoding']['address'] ?? null;

                if (! $address) {
                    return null;
                }

                $rawName = $address['city_district']
                    ?? $address['suburb']
                    ?? $address['borough']
                    ?? $address['municipality']
                    ?? $address['town']
                    ?? null;

                if (! $rawName) {
                    return null;
                }

                $name = GeodataService::normalizeDistrictName($rawName);
                $district = GeodataService::matchDistrictByName($rawName);

                $city = $address['city'] ?? $address['town'] ?? null;
                $displayAddress = collect([
                    $address['road'] ?? null,
                    $address['house_number'] ?? null,
                    $rawName,
                    $city,
                ])->filter()->implode(', ');

                return [
                    'name' => $district?->name ?? $name,
                    'id' => $district?->id,
                    'code' => $district?->code,
                    'is_endemic' => $district?->is_endemic ?? false,
                    'admin_okrug' => $address['state_district'] ?? null,
                    'city' => $city,
                    'region' => $address['state'] ?? null,
                    'address' => $displayAddress ?: null,
                    'source' => 'nominatim',
                ];
            } catch (\Exception $e) {
                Log::error('Nominatim API exception', ['error' => $e->getMessage()]);

                return null;
            }
        });
    }
}
