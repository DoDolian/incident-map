<?php

namespace App\Jobs;

use App\Services\SystemHealthService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;

class CalculateDailyRiskJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 7200;

    public function handle(): void
    {
        $started = now();

        try {
            $exitCode = Artisan::call('risk:calculate-daily');

            SystemHealthService::record('risk_calculate', [
                'status' => $exitCode === 0 ? 'success' : 'failed',
                'last_run' => $started->toIso8601String(),
                'message' => $exitCode === 0
                    ? 'Расчёт завершён'
                    : 'Команда завершилась с ошибкой',
                'meta' => [
                    'exit_code' => $exitCode,
                    'output' => trim(Artisan::output()),
                ],
            ]);
        } catch (\Throwable $e) {
            SystemHealthService::record('risk_calculate', [
                'status' => 'failed',
                'last_run' => $started->toIso8601String(),
                'message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
