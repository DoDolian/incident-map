<?php

namespace App\Console\Commands;

use App\Models\District;
use App\Models\DistrictRisk;
use App\Services\GeodataService;
use App\Services\PearsonRiskService;
use App\Services\RiskArchiveService;
use App\Services\WeatherGridService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CalculateDailyRisk extends Command
{
    protected $signature = 'risk:calculate-daily {--force : Принудительный расчет}';

    protected $description = 'Рассчитать риск для всех районов на сегодня';

    public function handle(): int
    {
        $this->info('Начинаем расчет рисков...');
        $startTime = microtime(true);

        $districts = District::all();
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        if (RiskArchiveService::isTickSeason($yesterday)) {
            $promote = RiskArchiveService::promoteOperationalDate($yesterday, false);
            if (($promote['promoted'] ?? 0) > 0) {
                $this->line("  В архив перенесено за {$yesterday}: {$promote['promoted']} районов");
            }
        }

        $grid = WeatherGridService::loadLiveGrid();
        $coverage = WeatherGridService::evaluateGridCoverage($grid);

        $this->line("  Погода: сетка {$coverage['loaded']}/{$coverage['configured']} точек (live)...");

        if (! $coverage['sufficient']) {
            $this->error($coverage['message']);

            return self::FAILURE;
        }

        $stats = [
            'total' => $districts->count(),
            'processed' => 0,
            'errors' => 0,
            'grid_points' => $coverage['loaded'],
            'api_requests' => count($grid),
        ];

        $yesterdayRisks = DistrictRisk::where('date', now()->subDay()->toDateString())
            ->get()
            ->keyBy('district_id');

        foreach ($districts as $district) {
            try {
                $center = GeodataService::getDistrictCentroid($district)
                    ?? ['lat' => 55.75, 'lon' => 37.62];

                $weather = WeatherGridService::getWeatherForPoint(
                    $center['lat'],
                    $center['lon'],
                    $today,
                    'live',
                    $grid
                );

                if (! $weather) {
                    $this->warn("  Нет погоды для района {$district->name}");
                    $stats['errors']++;

                    continue;
                }

                $locationType = $this->getDistrictZoneType($district);

                $riskData = PearsonRiskService::calculateRisk(
                    (float) $weather['temperature'],
                    (float) $weather['humidity'],
                    $locationType,
                    $district->is_endemic,
                    [
                        'soil_temperature' => $weather['soil_temperature'] ?? null,
                        'soil_moisture' => $weather['soil_moisture'] ?? null,
                    ]
                );

                $delta = null;
                $yesterdayRisk = $yesterdayRisks[$district->id] ?? null;
                if ($yesterdayRisk) {
                    $delta = $riskData['risk'] - $yesterdayRisk->risk_score;
                }

                DistrictRisk::updateOrCreate(
                    ['district_id' => $district->id, 'date' => $today],
                    [
                        'risk_score' => $riskData['risk'],
                        'avg_temperature' => $weather['temperature'],
                        'avg_humidity' => $weather['humidity'],
                        'delta' => $delta,
                        'risk_level' => DistrictRisk::getLevel($riskData['risk']),
                        'factors' => [
                            't_score' => $riskData['t_score'],
                            'h_score' => $riskData['h_score'],
                            'k_loc' => $riskData['k_loc'],
                            'k_endemic' => $riskData['k_endemic'],
                            'raw_risk' => $riskData['raw_risk'],
                            'grid_points' => $weather['grid_points'] ?? count($grid),
                        ],
                    ]
                );

                $stats['processed']++;
            } catch (\Exception $e) {
                $this->error("Ошибка при расчете для {$district->name}: {$e->getMessage()}");
                Log::error('CalculateDailyRisk error', [
                    'district' => $district->name,
                    'error' => $e->getMessage(),
                ]);
                $stats['errors']++;
            }
        }

        $elapsed = round(microtime(true) - $startTime, 2);

        $this->newLine();
        $this->info('✅ Расчет завершен!');
        $this->line("  - Всего районов: {$stats['total']}");
        $this->line("  - Обработано: {$stats['processed']}");
        $this->line("  - Ошибок: {$stats['errors']}");
        $this->line("  - API-запросов (сетка): {$stats['api_requests']}");
        $this->line("  - Время: {$elapsed} сек.");

        $this->call('press:send');

        return $stats['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function getDistrictZoneType(District $district): string
    {
        $parkCount = $district->incidents()
            ->where('location_type', 'nature')
            ->count();

        $totalCount = $district->incidents()->count();

        if ($totalCount > 0 && ($parkCount / $totalCount) > 0.3) {
            return 'nature';
        }

        return 'city';
    }
}
