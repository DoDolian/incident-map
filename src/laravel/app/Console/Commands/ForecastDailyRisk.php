<?php

namespace App\Console\Commands;

use App\Services\RiskArchiveService;
use App\Services\RiskForecastService;
use Illuminate\Console\Command;

class ForecastDailyRisk extends Command
{
    protected $signature = 'risk:forecast-daily {--force : Пересчитать даже свежий кэш}';

    protected $description = 'Прогноз рисков на завтра (Open-Meteo Forecast + модель Пирсона)';

    public function handle(): int
    {
        $date = now()->addDay()->toDateString();

        if (! RiskArchiveService::isTickSeason($date)) {
            $this->warn("Дата {$date} вне сезона активности клещей (1 апр — 1 ноя).");

            return self::SUCCESS;
        }

        $this->info("Прогноз рисков на {$date}...");
        $gridPoints = count(\App\Services\WeatherGridService::getActiveAnchors());
        $this->line("  Погода: сетка {$gridPoints} точек + IDW...");

        $stats = RiskForecastService::buildForecast($date, (bool) $this->option('force'), function ($name, $current, $total, $cached) {
            if ($current === 1 || $current % 25 === 0 || $current === $total) {
                $this->line("  [{$current}/{$total}] ".($cached ? 'кэш: ' : '').$name);
            }
        });

        $this->newLine();
        $this->info('✅ Готово');
        $this->line("  Дата: {$stats['date']}");
        $this->line("  Районов: {$stats['processed']} / {$stats['total']}");
        $this->line("  Ошибок: {$stats['errors']}");

        if (! empty($stats['weather_source'])) {
            $this->line("  Погода: {$stats['weather_source']}");
        }

        if (! empty($stats['failed_districts'])) {
            $this->warn('  Не удалось: '.implode(', ', $stats['failed_districts']));
        }

        return $stats['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
