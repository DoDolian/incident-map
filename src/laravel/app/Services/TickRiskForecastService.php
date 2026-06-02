<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TickRiskForecastService
{
    public static function getForecast(float $lat, float $lon, int $days = 7): array
    {
        $now = Carbon::now();
        $promises = [];
        
        // 1. Формируем все URL для запросов
        for ($i = 0; $i < $days; $i++) {
            $date = $now->copy()->addDays($i);
            $startDate = $date->format('Y-m-d');
            $endDate = $date->format('Y-m-d');
            
            $url = 'https://api.open-meteo.com/v1/forecast?' . http_build_query([
                'latitude'   => $lat,
                'longitude'  => $lon,
                'start_date' => $startDate,
                'end_date'   => $endDate,
                'hourly'     => implode(',', [
                    'temperature_2m',
                    'relative_humidity_2m',
                    'weather_code',
                    'soil_temperature_6cm',
                    'soil_moisture_3_9cm'
                ]),
                'timezone'   => 'auto',
            ]);
            
            // Создаём асинхронный запрос
            $promises[$i] = Http::async()
                ->timeout(30)
                ->retry(2, 500)
                ->get($url);
        }
        
        // 2. Ждём выполнения всех запросов
        $responses = [];
        foreach ($promises as $i => $promise) {
            try {
                $responses[$i] = $promise->wait();
            } catch (\Exception $e) {
                Log::error("Не получилось вывести данные {$i}: " . $e->getMessage());
                $responses[$i] = null;
            }
        }
        
        // 3. Обрабатываем результаты
        $forecast = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $now->copy()->addDays($i);
            $response = $responses[$i] ?? null;
            
            // Если запрос не удался или нет данных
            if (!$response || $response->failed() || empty($response->json()['hourly']['time'])) {
                $forecast[] = self::emptyForecast($date);
                continue;
            }
            
            $data = $response->json();
            $forecast[] = self::processDayData($date, $data);
        }
        
        return $forecast;
    }
    
    /**
     * Создать пустой прогноз (все риски = 0)
     */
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
            'max_risk' => 0
        ];
    }
    
    /**
     * Обработать данные за один день
     */
    private static function processDayData(Carbon $date, array $data): array
    {
        $risks = [];
        
        for ($hour = 0; $hour <= 23; $hour++) {
            // Проверяем, есть ли данные для этого часа
            if (!isset($data['hourly']['time'][$hour])) {
                $risks[] = ['hour' => $hour, 'risk' => 0];
                continue;
            }
            
            // Рассчитываем риск для часа
            $temperature = $data['hourly']['temperature_2m'][$hour] ?? 0;
            $humidity = ($data['hourly']['relative_humidity_2m'][$hour] ?? 50) / 100;
            $weatherCode = $data['hourly']['weather_code'][$hour] ?? 0;
            $soilTemp = $data['hourly']['soil_temperature_6cm'][$hour] ?? 0;
            $soilMoisture = ($data['hourly']['soil_moisture_3_9cm'][$hour] ?? 50) / 100;
            
            $risk = TickService::calculateTickActivity(
                $temperature,
                $humidity,
                $weatherCode,
                $soilTemp,
                $soilMoisture
            );
            
            $risks[] = [
                'hour' => $hour,
                'risk' => round($risk * 100, 0)
            ];
        }
        
        return [
            'date' => $date->format('Y-m-d'),
            'day_name' => $date->translatedFormat('l'),
            'risks' => $risks,
            'max_risk' => max(array_column($risks, 'risk'))
        ];
    }
}