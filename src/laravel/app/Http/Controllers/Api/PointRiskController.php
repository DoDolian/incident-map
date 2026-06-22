<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PearsonRiskService;
use App\Services\LocationClassifier;
use App\Services\WeatherService;
use Illuminate\Http\Request;

class PointRiskController extends Controller
{
    public function getRisk(Request $request)
    {
        $request->validate([
            'lat' => 'required|numeric',
            'lon' => 'required|numeric'
        ]);
        
        $lat = $request->lat;
        $lon = $request->lon;
        
        // 1. Определяем тип локации
        $location = LocationClassifier::classify($lat, $lon);
        
        // 2. Получаем район (для эндемичности)
        $district = LocationClassifier::getDistrict($lat, $lon);
        $isEndemic = false;
        
        if ($district && isset($district['name'])) {
            $districtModel = \App\Models\District::where('name', $district['name'])->first();
            $isEndemic = $districtModel?->is_endemic ?? false;
        }
        
        // 3. Получаем текущую погоду и качество воздуха
        $weather = WeatherService::fetchCurrent($lat, $lon);
        $airQuality = WeatherService::fetchAirQuality($lat, $lon);

        if (! $weather) {
            return response()->json(['error' => 'Не удалось получить данные о погоде'], 500);
        }

        $pm25 = $airQuality['pm25'] ?? null;

        // 4. Рассчитываем риск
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

        // 5. Формируем ответ
        return response()->json([
            'location' => [
                'lat' => $lat,
                'lon' => $lon,
                'name' => $location['name'],
                'type' => $location['type'],
                'district' => $district['name'] ?? null,
                'is_endemic' => $isEndemic,
            ],
            'monitoring_data' => [
                'current_temp' => $weather['temperature'],
                'current_humidity' => $weather['humidity'],
                'index_activity' => round($activityIndex, 3),
                'pearson_weights_used' => $riskData['weights_used'],
            ],
            'risk_assessment' => [
                'score' => $riskData['risk'],
                'level' => $riskData['level'],
                't_score' => $riskData['t_score'],
                'h_score' => $riskData['h_score'],
                'alert_sent' => PearsonRiskService::shouldTriggerPressRelease(
                    $riskData['risk'],
                    $location['type']
                ),
            ],
            'factors' => [
                'temperature' => $weather['temperature'],
                'humidity' => $weather['humidity'],
                'pollution_impact' => PearsonRiskService::pollutionImpactLabel($pm25),
                'pm25' => $pm25,
            ],
            'recommendations' => $this->getRecommendations($riskData['risk'], $location['type'], $isEndemic),
            'endemic_warning' => $isEndemic ? 'Район эндемичен по клещевому энцефалиту' : null,
        ]);
    }
    
    private function getRecommendations(float $risk, string $zoneType, bool $isEndemic): string
    {
        if ($risk >= 0.8) {
            return "КРИТИЧЕСКИЙ РИСК! " . ($isEndemic ? "Эндемичный район! " : "") . 
                   "Носите закрытую одежду, используйте репелленты, после прогулки осматривайте себя.";
        }
        
        if ($risk >= 0.5) {
            return "Высокий риск укусов. Рекомендуется закрытая одежда и репелленты.";
        }
        
        if ($risk >= 0.2) {
            return "Умеренный риск. Будьте внимательны в высокой траве.";
        }
        
        return "Низкий риск. Обычные меры предосторожности.";
    }
}