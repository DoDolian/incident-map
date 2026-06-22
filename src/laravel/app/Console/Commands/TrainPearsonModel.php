<?php

namespace App\Console\Commands;

use App\Models\ModelWeight;
use App\Services\PearsonRiskService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class TrainPearsonModel extends Command
{
    protected $signature = 'pearson:train {--force : Принудительное обучение даже при малом количестве данных}';

    protected $description = 'Переобучить модель Пирсона с учётом сезонности';

    public function handle()
    {
        $month = (int) config('pearson.training.season_start_month', 4);
        $day = (int) config('pearson.training.season_start_day', 1);
        $seasonStart = Carbon::create(now()->year, $month, $day);

        if (now()->lt($seasonStart)) {
            $this->warn("Сезон клещей ещё не начался (начинается {$day}.{$month}).");
            if (! $this->option('force')) {
                $this->info('Используйте --force для принудительного обучения.');

                return;
            }
            $this->warn('Принудительное обучение с ограниченными данными.');
        }

        $windowDays = (int) config('pearson.training.window_days', 60);

        foreach (['nature', 'city'] as $zone) {
            $this->info("Обучение для зоны: {$zone}");

            $weights = PearsonRiskService::calculatePearsonWeights($zone, $windowDays);

            ModelWeight::updateOrCreate(
                ['zone_type' => $zone],
                [
                    'w_temp' => $weights['w_temp'],
                    'w_hum' => $weights['w_hum'],
                    'r_temp' => $weights['r_temp'] ?? null,
                    'r_hum' => $weights['r_hum'] ?? null,
                    'sample_size' => $weights['sample_size'] ?? 0,
                    'last_update' => now(),
                    'metadata' => [
                        'factor_stats' => $weights['factor_stats'] ?? null,
                        'trained_at' => now()->toIso8601String(),
                        'window_days' => $windowDays,
                    ],
                ]
            );

            $this->info("  w_temp={$weights['w_temp']}, w_hum={$weights['w_hum']}");
            $this->info("  r_temp=".($weights['r_temp'] ?? '—').", r_hum=".($weights['r_hum'] ?? '—'));
            $this->info("  Выборка: {$weights['sample_size']} точек");
        }

        $this->info('Обучение модели завершено');
    }
}
