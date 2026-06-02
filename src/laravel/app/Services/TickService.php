<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class TickService
{
    /**
     * Parameter 'start_date' is out of allowed range from 2026-01-10 to 2026-04-28"
     */
    public static function getHourlyWeatherData(float $latitude, float $longitude, string $datetime): ?array
    {
        $date = Carbon::parse($datetime);
        $baseUrl = 'https://api.open-meteo.com/v1/forecast';
        $url = $baseUrl . '?' . http_build_query([
            'latitude'   => $latitude,
            'longitude'  => $longitude,
            'start_date' => $date->format('Y-m-d'),
            'end_date'   => $date->format('Y-m-d'),
            'hourly'     => join(',', [
                'temperature_2m',
                'relative_humidity_2m',
                'weather_code',
                'soil_temperature_6cm',
                'soil_moisture_3_9cm',
                'soil_moisture_27_81cm'
            ]),
            'timezone'   => 'auto',
        ]);
        $response = Http::get($url);

        if ($response->failed() || empty($response['hourly']['time'])) {
            Log::error('Open-Meteo API failed', ['url' => $url]);
            throw new Exception('Не удалось получить данные погоды');
        }

        $data = $response->json();
        //print_r($data);
        $hourIndex = $date->hour;

        if (!isset($data['hourly']['time'][$hourIndex])) {
            throw new Exception("Данные для часа {$hourIndex} не найдены");
        }

        // Конвертируем влажность из процентов в доли (0.0–1.0)
        $relativeHumidity = isset($data['hourly']['relative_humidity_2m'][$hourIndex])
            ? $data['hourly']['relative_humidity_2m'][$hourIndex]
            : null;

        // Конвертируем влажность почвы из процентов в доли (0.0–1.0)
        $soilMoisture = isset($data['hourly']['soil_moisture_3_9cm'][$hourIndex])
            ? $data['hourly']['soil_moisture_3_9cm'][$hourIndex]
            : null;

        return [
            'datetime'               => $data['hourly']['time'][$hourIndex],
            'temperature_2m'         => $data['hourly']['temperature_2m'][$hourIndex] ?? null,
            'relative_humidity_2m'   => $relativeHumidity,
            'weather_code'           => $data['hourly']['weather_code'][$hourIndex] ?? null,
            'soil_temperature_6cm'   => $data['hourly']['soil_temperature_6cm'][$hourIndex] ?? null,
            'soil_moisture_3_9cm'    => $soilMoisture,
            'soil_moisture_27_81cm'   => $data['hourly']['soil_moisture_27_81cm'][$hourIndex] ?? null,


        ];
    }

    public static function calculateTickActivityFromHourlyData(?array $hourlyData, int $hour): float
    {
        if (!$hourlyData || !isset($hourlyData['hourly']['time'][$hour])) {
            return 0.0;
        }

        return static::calculateTickActivity(
            $hourlyData['hourly']['temperature_2m'][$hour] ?? 0,
            ($hourlyData['hourly']['relative_humidity_2m'][$hour] ?? 50) / 100, // переводим % в доли
            $hourlyData['hourly']['weather_code'][$hour] ?? 0,
            $hourlyData['hourly']['soil_temperature_6cm'][$hour] ?? 0,
            ($hourlyData['hourly']['soil_moisture_3_9cm'][$hour] ?? 50) / 100
        );
    }
    /**
     * Рассчитывает активность клещей на основе метеоданных и параметров почвы.
     *
     * @param float $temperature_2m        Температура воздуха на высоте 2 м, °C
     * @param float $relative_humidity_2m  Относительная влажность воздуха (0.0–1.0)
     * @param int   $weather_code          Код погоды WMO (0–99 и выше)
     * @param float $soil_temperature_6cm  Температура почвы на глубине 6 см, °C
     * @param float $soil_moisture_3_9cm   Влажность почвы (0.0–1.0)
     *
     * @return float Активность клещей от 0 до 1
     */

    static public function getTickRisk(float $latitude, float $longitude, string $startDatetime, string $endDatetime): float
    {
        try {
            $forecast = TickService::getHourlyWeatherData($latitude, $longitude, $startDatetime, $endDatetime);

            // Добавьте проверку на наличие данных
            if (!$forecast || !isset($forecast['temperature_2m'])) {
                return 0.0;
            }

            $tickActivity = static::calculateTickActivity(
                $forecast['temperature_2m'] ?? 0,
                $forecast['relative_humidity_2m'] ?? 0.5,
                $forecast['weather_code'] ?? 0,
                $forecast['soil_temperature_6cm'] ?? 0,
                $forecast['soil_moisture_3_9cm'] ?? 0.5
            );
            return $tickActivity;
        } catch (\Exception $e) {
            // Логируем ошибку, но возвращаем 0
            Log::error('Tick risk calculation error: ' . $e->getMessage());
            return 0.0;
        }
    }

    static public function calculateTickActivity(
        float $temperature_2m,
        float $relative_humidity_2m,
        int $weather_code,
        float $soil_temperature_6cm,
        float $soil_moisture_3_9cm
    ): float {
        // print_r([
        //     $temperature_2m,
        //     $relative_humidity_2m,
        //     $weather_code,
        //     $soil_temperature_6cm,
        //     $soil_moisture_3_9cm
        // ]);

        // Фактор температуры воздуха (пороги в °C)
        $temperatureFactor = function (float $temp): float {
            if ($temp < 5) return 0.0;
            if ($temp > 35) return 0.0;
            if ($temp >= 15 && $temp <= 25) return 1.0;
            if ($temp < 15) return ($temp - 5) / (15 - 5);
            return 1 - ($temp - 25) / (35 - 25);
        };

        // Фактор относительной влажности воздуха (в процентах 0–100)
        $humidityFactor = function (float $rh): float {
            // Ниже 30% – активность нулевая, выше 70% – максимальная
            if ($rh < 30) return 0.4;
            if ($rh >= 70) return 1.0;
            return ($rh - 30) / (70 - 30); // линейный рост от 30% до 70%
        };

        // Фактор погодных условий (код WMO)
        $weatherFactor = function (int $code): float {
            $map = [
                0   => 0.3,   // Ясно
                1   => 0.5,   // Преимущественно ясно
                2   => 0.5,   // Переменная облачность
                3   => 0.7,   // Облачно
                45  => 0.6,   // Туман
                48  => 0.6,   // Туман с изморозью
                51  => 0.4,   // Морось слабая
                53  => 0.4,   // Морось умеренная
                55  => 0.4,   // Морось густая
                61  => 0.2,   // Дождь слабый
                63  => 0.2,   // Дождь умеренный
                65  => 0.2,   // Дождь сильный
                71  => 0.1,   // Снег слабый
                73  => 0.1,   // Снег умеренный
                75  => 0.1,   // Снег сильный
                80  => 0.15,  // Ливневый дождь
                81  => 0.15,  // Ливень умеренный
                82  => 0.15,  // Ливень сильный
                95  => 0.05,  // Гроза
                96  => 0.05,  // Гроза с градом
                99  => 0.05,  // Сильная гроза
            ];
            return $map[$code] ?? 0.5;
        };

        // Фактор температуры почвы (пороги в °C)
        $soilTempFactor = function (float $temp): float {
            if ($temp < 3) return 0.0;
            if ($temp > 32) return 0.0;
            if ($temp >= 12 && $temp <= 22) return 1.0;
            if ($temp < 12) return ($temp - 3) / (12 - 3);
            return 1 - ($temp - 22) / (32 - 22);
        };

        // Фактор влажности почвы (в долях 0.0–1.0)
        $soilMoistureFactor = function (float $moist): float {
            if ($moist < 0.2) return 0.0;                    // ниже 20% → 0
            if ($moist >= 0.4 && $moist <= 0.7) return 1.0;  // оптимум 40–70% → 1
            if ($moist < 0.4) return ($moist - 0.2) / (0.4 - 0.2); // рост 20→40%
            // выше 70%: плавное снижение до 0.6 при 100%
            return 1.0 - (($moist - 0.7) / (1.0 - 0.7)) * 0.4;
        };

        // Вычисляем каждый фактор
        $t = $temperatureFactor($temperature_2m);
        $rh = $humidityFactor($relative_humidity_2m);
        $w = $weatherFactor($weather_code);
        $st = $soilTempFactor($soil_temperature_6cm);
        $sm = $soilMoistureFactor($soil_moisture_3_9cm);

        // print_r([$t, $rh, $w, $st, $sm]);

        // Итоговая активность – произведение всех факторов
        $others =  ($rh + $w + $st + $sm) / 4;

        $activity = ($t * 0.7) + ($others * 0.3);

        return min(1.0, max(0.0, $activity));
    }
}
