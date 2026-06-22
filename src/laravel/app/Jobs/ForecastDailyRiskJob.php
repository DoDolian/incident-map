<?php

namespace App\Jobs;

use App\Services\SystemHealthService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;

class ForecastDailyRiskJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public function handle(): void
    {
        $started = now();

        try {
            $exitCode = Artisan::call('risk:forecast-daily');

            SystemHealthService::record('risk_forecast', [
                'status' => $exitCode === 0 ? 'success' : 'failed',
                'last_run' => $started->toIso8601String(),
                'message' => $exitCode === 0 ? 'Прогноз обновлён' : 'Ошибка прогноза',
                'meta' => ['exit_code' => $exitCode, 'output' => trim(Artisan::output())],
            ]);
        } catch (\Throwable $e) {
            SystemHealthService::record('risk_forecast', [
                'status' => 'failed',
                'last_run' => $started->toIso8601String(),
                'message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
