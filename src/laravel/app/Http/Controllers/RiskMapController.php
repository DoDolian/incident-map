<?php

namespace App\Http\Controllers;

use App\Models\DistrictRisk;
use App\Services\GeodataService;
use App\Services\PearsonRiskService;
use App\Services\RiskMapDataService;
use App\Services\WeatherService;
use Illuminate\Http\Request;

class RiskMapController extends Controller
{
    /**
     * API для карты - получение данных в GeoJSON формате
     */
    public function geoJson(Request $request)
    {
        $today = now()->toDateString();
        
        $geoJson = RiskMapDataService::loadDistrictsGeoJson();

        if (! $geoJson) {
            return response()->json(['error' => 'GeoJSON not found. Run: php artisan geodata:sync'], 404);
        }

        $risks = DistrictRisk::with('district')
            ->where('date', $today)
            ->get()
            ->map(fn ($risk) => [
                'district_name' => $risk->district->name,
                'risk_score' => $risk->risk_score,
                'risk_level' => $risk->risk_level ?? DistrictRisk::getLevel($risk->risk_score),
                'is_endemic' => $risk->district->is_endemic,
                'temperature' => $risk->avg_temperature,
                'humidity' => $risk->avg_humidity,
                'delta' => $risk->delta,
            ]);

        return response()->json(GeodataService::enrichGeoJsonWithRisks($geoJson, $risks->keyBy('district_name')));
    }
    
    /**
     * Погода и качество воздуха для панели на карте (прокси с fallback).
     */
    public function pointWeather(Request $request)
    {
        $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lon' => 'required|numeric|between:-180,180',
        ]);

        $lat = (float) $request->lat;
        $lon = (float) $request->lon;

        $data = WeatherService::fetchMapPanel($lat, $lon);

        if (! $data['weather'] && ! $data['air_quality']) {
            return response()->json([
                'error' => 'Не удалось получить данные о погоде',
                'message' => 'Open-Meteo и Met.no недоступны. Данные на карте могут быть неполными.',
                'sources_tried' => $data['sources_tried'] ?? ['open-meteo', 'met.no'],
                'available' => false,
            ], 503);
        }

        return response()->json($data);
    }

    /**
     * Адрес по координатам (Nominatim, для формы инцидента).
     */
    public function reverseGeocode(Request $request)
    {
        $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lon' => 'required|numeric|between:-180,180',
        ]);

        $lat = (float) $request->lat;
        $lon = (float) $request->lon;
        $district = \App\Services\LocationClassifier::getDistrict($lat, $lon);

        return response()->json([
            'address' => \App\Services\LocationClassifier::getAddressForPoint($lat, $lon)
                ?? $district['address']
                ?? null,
            'district' => $district['name'] ?? null,
        ]);
    }

    /**
     * Получить риск для конкретной точки
     */
    public function pointRisk(Request $request)
    {
        $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lon' => 'required|numeric|between:-180,180',
        ]);
        
        $lat = $request->lat;
        $lon = $request->lon;
        
        // Определяем тип локации
        $location = \App\Services\LocationClassifier::classify($lat, $lon);
        $district = \App\Services\LocationClassifier::getDistrict($lat, $lon);
        
        $weather = WeatherService::fetchCurrent($lat, $lon);
        $airQuality = WeatherService::fetchAirQuality($lat, $lon);

        if (! $weather) {
            return response()->json([
                'error' => 'Не удалось получить погоду',
                'message' => 'Сервисы Open-Meteo и Met.no временно недоступны. Попробуйте позже.',
                'sources_tried' => ['open-meteo', 'met.no'],
            ], 503);
        }

        $isEndemic = $district['is_endemic'] ?? false;

        $pm25 = $airQuality['pm25'] ?? null;

        // Рассчитываем риск
        $riskData = PearsonRiskService::calculateRisk(
            $weather['temperature'],
            $weather['humidity'],
            $location['type'],
            $isEndemic,
            [
                'soil_temperature' => $weather['soil_temperature'] ?? null,
                'soil_moisture' => $weather['soil_moisture'] ?? null,
                'pm25' => $pm25,
            ]
        );

        $activityIndex = PearsonRiskService::calculateActivityIndex($weather);
        $alertSent = PearsonRiskService::shouldTriggerPressRelease(
            $riskData['risk'],
            $location['type']
        );

        return response()->json([
            'location' => [
                'lat' => $lat,
                'lon' => $lon,
                'name' => $location['name'],
                'type' => $location['type'],
                'district' => $district['name'] ?? null,
                'admin_okrug' => $district['admin_okrug'] ?? null,
                'address' => $district['address'] ?? null,
                'city' => $district['city'] ?? null,
                'is_endemic' => $isEndemic,
                'district_source' => $district['source'] ?? null,
                'within_moscow' => GeodataService::isWithinMoscowBounds((float) $lat, (float) $lon),
            ],
            'monitoring_data' => [
                'current_temp' => $weather['temperature'],
                'current_humidity' => $weather['humidity'],
                'index_activity' => round($activityIndex, 3),
                'pearson_weights_used' => [
                    'temp' => $riskData['weights_used']['w_temp'],
                    'hum' => $riskData['weights_used']['w_hum'],
                ],
            ],
            'risk_assessment' => [
                'score' => $riskData['risk'],
                'level' => $riskData['level'],
                't_score' => $riskData['t_score'],
                'h_score' => $riskData['h_score'],
                'alert_sent' => $alertSent,
            ],
            'factors' => [
                'temperature' => $weather['temperature'],
                'humidity' => $weather['humidity'],
                'pollution_impact' => PearsonRiskService::pollutionImpactLabel($pm25),
                'pm25' => $pm25,
            ],
            'weather' => array_merge($weather, [
                'source_label' => match ($weather['source'] ?? '') {
                    'open-meteo' => 'Open-Meteo',
                    'met.no' => 'Met.no (резерв)',
                    default => $weather['source'] ?? 'unknown',
                },
            ]),
            'risk' => $riskData,
            'recommendations' => $this->getRecommendations($riskData['risk'], $location['type'], $isEndemic),
        ]);
    }
    
    private function getRecommendations(float $risk, string $zoneType, bool $isEndemic): string
    {
        $base = match(true) {
            $risk >= 0.8 => "КРИТИЧЕСКИЙ РИСК! " . 
                ($isEndemic ? "ЭНДЕМИЧНЫЙ РАЙОН! " : "") . 
                "Носите закрытую одежду, используйте репелленты, после прогулки осматривайте себя и одежду.",
            $risk >= 0.5 => "Высокий риск укусов. " . 
                ($isEndemic ? "Район эндемичен! " : "") .
                "Рекомендуется закрытая одежда и репелленты.",
            $risk >= 0.2 => "Умеренный риск. Будьте внимательны в высокой траве и парках.",
            default => "Низкий риск. Обычные меры предосторожности."
        };
        
        if ($zoneType === 'nature') {
            $base .= " При нахождении в парке/лесу будьте особенно внимательны.";
        }
        
        return $base;
    }
}