<?php

namespace App\Services;

use App\Models\ControlPoint;
use App\Models\Incident;
use App\Models\ModelWeight;
use App\Models\PearsonHistory;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PearsonRiskService
{
    /**
     * Рассчитать веса Пирсона с учётом сезонности.
     */
    public static function calculatePearsonWeights(string $zoneType, ?int $maxDays = null): array
    {
        $maxDays = $maxDays ?? (int) config('pearson.training.window_days', 60);
        $minSample = (int) config('pearson.training.min_sample_size', 30);
        $seasonStart = self::getSeasonStartDate();
        $daysSinceSeasonStart = $seasonStart->diffInDays(now());

        if ($daysSinceSeasonStart < $maxDays) {
            $startDate = $seasonStart;
            Log::info("Pearson: начало сезона, {$daysSinceSeasonStart} дн. с {$seasonStart->toDateString()}");
        } else {
            $startDate = now()->subDays($maxDays);
            Log::info("Pearson: скользящее окно {$maxDays} дней");
        }

        $rawData = self::collectData($zoneType, $startDate);
        $allData = self::balanceSamples($rawData);

        if ($allData->count() < $minSample) {
            Log::warning("Pearson: недостаточно данных ({$allData->count()} < {$minSample}) для зоны {$zoneType}");

            return self::defaultWeightsResult($zoneType, $allData->count());
        }

        $rTemp = self::pearsonCorrelation($allData, 'temp', 'occurrence');
        $rHum = self::pearsonCorrelation($allData, 'humidity', 'occurrence');
        $factorStats = self::computeFactorStats($allData);

        $absRtemp = abs($rTemp);
        $absRhum = abs($rHum);
        $sum = $absRtemp + $absRhum;

        if ($sum == 0) {
            return self::defaultWeightsResult($zoneType, $allData->count(), $rTemp, $rHum, $factorStats);
        }

        $weights = [
            'w_temp' => round($absRtemp / $sum, 4),
            'w_hum' => round($absRhum / $sum, 4),
            'r_temp' => round($rTemp, 4),
            'r_hum' => round($rHum, 4),
            'sample_size' => $allData->count(),
            'factor_stats' => $factorStats,
        ];

        self::saveHistory($zoneType, $weights);

        return $weights;
    }

    /**
     * Расчёт риска для точки по обученной модели Пирсона.
     */
    public static function calculateRisk(
        float $temperature,
        float $humidity,
        string $zoneType,
        bool $isEndemic = false,
        array $extraFactors = []
    ): array {
        $model = ModelWeight::getModel($zoneType);

        $rTemp = $model['r_temp'] ?? 0;
        $rHum = $model['r_hum'] ?? 0;
        $stats = $model['factor_stats'] ?? null;

        $tScore = self::factorScore(
            $temperature,
            $rTemp,
            $stats['temp'] ?? null,
            'temperature'
        );

        $hScore = self::factorScore(
            $humidity,
            $rHum,
            $stats['humidity'] ?? null,
            'humidity'
        );

        $rawRisk = ($model['w_temp'] * $tScore) + ($model['w_hum'] * $hScore);

        $kLoc = (float) (config("pearson.modifiers.location.{$zoneType}")
            ?? config('pearson.modifiers.location.city', 0.2));
        $kEndemic = $isEndemic
            ? (float) config('pearson.modifiers.endemic', 1.5)
            : 1.0;
        $kHum = self::humidityMultiplier($humidity);

        $kExtra = 1.0;
        if (isset($extraFactors['soil_moisture']) && $extraFactors['soil_moisture'] !== null) {
            $kExtra *= self::soilMoistureFactor((float) $extraFactors['soil_moisture']);
        }
        if (isset($extraFactors['soil_temperature']) && $extraFactors['soil_temperature'] !== null) {
            $kExtra *= self::soilTemperatureFactor((float) $extraFactors['soil_temperature']);
        }
        if (isset($extraFactors['pm25']) && $extraFactors['pm25'] !== null) {
            $kExtra *= self::pollutionFactor((float) $extraFactors['pm25'], $zoneType);
        }

        $finalRisk = min(1.0, $rawRisk * $kLoc * $kEndemic * $kHum * $kExtra);

        return [
            'risk' => round($finalRisk, 3),
            'level' => self::getRiskLevel($finalRisk),
            't_score' => round($tScore, 3),
            'h_score' => round($hScore, 3),
            'weights_used' => [
                'w_temp' => $model['w_temp'],
                'w_hum' => $model['w_hum'],
                'r_temp' => $model['r_temp'],
                'r_hum' => $model['r_hum'],
                'sample_size' => $model['sample_size'] ?? 0,
            ],
            'k_loc' => $kLoc,
            'k_endemic' => $kEndemic,
            'k_hum' => round($kHum, 3),
            'k_extra' => round($kExtra, 3),
            'raw_risk' => round($rawRisk, 3),
        ];
    }

    /**
     * Индекс активности клещей I_norm (0–1) для API.
     */
    public static function calculateActivityIndex(array $weather): float
    {
        return TickService::calculateTickActivity(
            (float) ($weather['temperature'] ?? 0),
            (float) ($weather['humidity'] ?? 50),
            (int) ($weather['weather_code'] ?? 0),
            (float) ($weather['soil_temperature'] ?? 10),
            (float) ($weather['soil_moisture'] ?? 0.5),
        );
    }

    /**
     * K_hum: при сухости <30% клещ неактивен, при >70% — максимум.
     */
    public static function humidityMultiplier(float $humidity): float
    {
        $dry = (float) config('pearson.factors.humidity.k_hum_dry', 30);
        $optimal = (float) config('pearson.factors.humidity.k_hum_optimal', 70);

        if ($humidity < $dry) {
            return max(0.05, $humidity / $dry * 0.1);
        }
        if ($humidity >= $optimal) {
            return 1.0;
        }

        return ($humidity - $dry) / ($optimal - $dry);
    }

    /**
     * P_norm (инвертированный): в чистых парках риск выше, в промзонах — ниже.
     */
    public static function pollutionFactor(float $pm25, string $zoneType): float
    {
        if ($zoneType === 'city') {
            return 1.0;
        }

        $good = (float) config('pearson.factors.pollution.pm25_good', 12);
        $high = (float) config('pearson.factors.pollution.pm25_high', 55);

        if ($pm25 <= $good) {
            return 1.0;
        }
        if ($pm25 >= $high) {
            return 0.3;
        }

        return 1.0 - (($pm25 - $good) / ($high - $good)) * 0.7;
    }

    public static function pollutionImpactLabel(?float $pm25): string
    {
        if ($pm25 === null) {
            return 'Unknown';
        }

        if ($pm25 <= 12) {
            return 'Low';
        }
        if ($pm25 <= 35.4) {
            return 'Moderate';
        }
        if ($pm25 <= 55.4) {
            return 'High';
        }

        return 'Very High';
    }

    public static function shouldTriggerPressRelease(float $risk, string $zoneType): bool
    {
        $critical = (float) config('pearson.risk_thresholds.critical', 0.8);
        $natureThreshold = (float) config('pearson.risk_thresholds.press_release_nature', 0.7);

        if ($risk >= $critical) {
            return true;
        }

        return $zoneType === 'nature' && $risk >= $natureThreshold;
    }

    private static function getSeasonStartDate(): Carbon
    {
        $month = (int) config('pearson.training.season_start_month', 4);
        $day = (int) config('pearson.training.season_start_day', 1);
        $currentYear = now()->year;
        $seasonStart = Carbon::create($currentYear, $month, $day, 0, 0, 0);

        if (now()->lt($seasonStart)) {
            return Carbon::create($currentYear - 1, $month, $day, 0, 0, 0);
        }

        return $seasonStart;
    }

    private static function collectData(string $zoneType, Carbon $startDate): Collection
    {
        $realBites = Incident::where('location_type', $zoneType)
            ->where('occured_on', '>=', $startDate)
            ->whereNotNull('temperature_2m')
            ->whereNotNull('humidity')
            ->get(['temperature_2m as temp', 'humidity', DB::raw('1 as occurrence')]);

        $zeroBites = ControlPoint::where('zone_type', $zoneType)
            ->where('check_date', '>=', $startDate->toDateString())
            ->whereNotNull('temperature')
            ->whereNotNull('humidity')
            ->get(['temperature as temp', 'humidity', DB::raw('0 as occurrence')]);

        return $realBites->concat($zeroBites);
    }

    /**
     * Балансирует выборку: ограничивает число «нулевых» точек относительно укусов.
     */
    private static function balanceSamples(Collection $data): Collection
    {
        $positives = $data->where('occurrence', 1)->values();
        $negatives = $data->where('occurrence', 0)->values();
        $ratio = (int) config('pearson.training.negative_ratio', 3);

        if ($positives->isEmpty()) {
            return $data;
        }

        $maxNegatives = max($positives->count() * $ratio, $positives->count());

        if ($negatives->count() > $maxNegatives) {
            $negatives = $negatives->random($maxNegatives);
        }

        return $positives->concat($negatives);
    }

    private static function computeFactorStats(Collection $data): array
    {
        $temps = $data->pluck('temp')->map(fn ($v) => (float) $v);
        $hums = $data->pluck('humidity')->map(fn ($v) => (float) $v);

        return [
            'temp' => [
                'min' => $temps->min(),
                'max' => $temps->max(),
                'mean' => round($temps->avg(), 2),
            ],
            'humidity' => [
                'min' => $hums->min(),
                'max' => $hums->max(),
                'mean' => round($hums->avg(), 2),
            ],
        ];
    }

    private static function defaultWeightsResult(
        string $zoneType,
        int $sampleSize,
        float $rTemp = 0,
        float $rHum = 0,
        ?array $factorStats = null
    ): array {
        $defaults = config("pearson.default_weights.{$zoneType}")
            ?? config('pearson.default_weights.city');

        return [
            'w_temp' => $defaults['w_temp'],
            'w_hum' => $defaults['w_hum'],
            'r_temp' => $rTemp,
            'r_hum' => $rHum,
            'sample_size' => $sampleSize,
            'factor_stats' => $factorStats,
        ];
    }

    private static function saveHistory(string $zoneType, array $weights): void
    {
        PearsonHistory::create([
            'zone_type' => $zoneType,
            'w_temp' => $weights['w_temp'],
            'w_hum' => $weights['w_hum'],
            'r_temp' => $weights['r_temp'],
            'r_hum' => $weights['r_hum'],
            'sample_size' => $weights['sample_size'],
            'calculated_at' => now()->toDateString(),
            'metadata' => [
                'season_start' => self::getSeasonStartDate()->toDateString(),
                'calculation_method' => 'pearson',
                'factor_stats' => $weights['factor_stats'] ?? null,
            ],
        ]);
    }

    private static function pearsonCorrelation(Collection $data, string $xField, string $yField): float
    {
        $n = $data->count();
        if ($n < 2) {
            return 0;
        }

        $sumX = 0;
        $sumY = 0;
        $sumXY = 0;
        $sumX2 = 0;
        $sumY2 = 0;

        foreach ($data as $row) {
            $x = (float) $row->{$xField};
            $y = (float) $row->{$yField};

            $sumX += $x;
            $sumY += $y;
            $sumXY += $x * $y;
            $sumX2 += $x * $x;
            $sumY2 += $y * $y;
        }

        $denominator = sqrt(($sumX2 - $sumX * $sumX / $n) * ($sumY2 - $sumY * $sumY / $n));

        if ($denominator == 0) {
            return 0;
        }

        return ($sumXY - $sumX * $sumY / $n) / $denominator;
    }

    /**
     * Нормировка фактора [0, 1] с учётом знака корреляции Пирсона.
     */
    private static function factorScore(
        float $value,
        ?float $correlation,
        ?array $stats,
        string $factorType
    ): float {
        $r = $correlation ?? 0;

        if ($stats && isset($stats['min'], $stats['max'])) {
            $range = (float) $stats['max'] - (float) $stats['min'];
            if ($range > 0) {
                $normalized = max(0, min(1, ($value - (float) $stats['min']) / $range));

                return $r >= 0 ? $normalized : (1 - $normalized);
            }
        }

        if ($factorType === 'temperature') {
            $mean = (float) config('pearson.factors.temperature.gaussian_mean', 20);
            $std = (float) config('pearson.factors.temperature.gaussian_std', 8);
            $score = self::gaussianScore($value, $mean, $std);

            return $r >= 0 ? $score : (1 - $score);
        }

        $min = (float) config('pearson.factors.humidity.min', 30);
        $max = (float) config('pearson.factors.humidity.max', 80);
        $score = min(1, max(0, ($value - $min) / max($max - $min, 1)));

        return $r >= 0 ? $score : (1 - $score);
    }

    private static function soilMoistureFactor(float $moisture): float
    {
        $dry = (float) config('pearson.factors.soil_moisture.dry_threshold', 0.2);
        $optMin = (float) config('pearson.factors.soil_moisture.optimal_min', 0.4);
        $optMax = (float) config('pearson.factors.soil_moisture.optimal_max', 0.7);

        if ($moisture < $dry) {
            return 0;
        }
        if ($moisture >= $optMin && $moisture <= $optMax) {
            return 1.0;
        }
        if ($moisture < $optMin) {
            return ($moisture - $dry) / ($optMin - $dry);
        }

        return max(0.6, 1.0 - (($moisture - $optMax) / 0.3) * 0.4);
    }

    private static function soilTemperatureFactor(float $soilTemp): float
    {
        // Клещи активнее при почвенной температуре 8–15 °C
        if ($soilTemp < 4 || $soilTemp > 22) {
            return 0.5;
        }
        if ($soilTemp >= 8 && $soilTemp <= 15) {
            return 1.0;
        }
        if ($soilTemp < 8) {
            return 0.5 + (($soilTemp - 4) / 4) * 0.5;
        }

        return 1.0 - (($soilTemp - 15) / 7) * 0.3;
    }

    private static function gaussianScore(float $value, float $mean, float $stdDev): float
    {
        return exp(-pow($value - $mean, 2) / (2 * pow($stdDev, 2)));
    }

    private static function getRiskLevel(float $risk): string
    {
        $thresholds = config('pearson.risk_thresholds');

        if ($risk >= ($thresholds['critical'] ?? 0.8)) {
            return 'CRITICAL';
        }
        if ($risk >= ($thresholds['high'] ?? 0.5)) {
            return 'HIGH';
        }
        if ($risk >= ($thresholds['moderate'] ?? 0.2)) {
            return 'MODERATE';
        }

        return 'LOW';
    }
}
