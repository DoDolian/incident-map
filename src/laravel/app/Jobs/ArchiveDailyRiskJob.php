<?php

namespace App\Jobs;

use App\Services\SystemHealthService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;

class ArchiveDailyRiskJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 7200;

    public function handle(): void
    {
        $started = now();

        try {
            $exitCode = Artisan::call('risk:archive-daily');

            if ($exitCode !== 0) {
                SystemHealthService::recordArchiveRun(
                    [
                        'date' => now()->subDay()->toDateString(),
                        'errors' => 1,
                        'message' => trim(Artisan::output()) ?: 'Ошибка архивирования',
                    ],
                    $exitCode,
                    $started
                );
            }
        } catch (\Throwable $e) {
            SystemHealthService::recordArchiveRun(
                ['date' => now()->subDay()->toDateString(), 'errors' => 1, 'message' => $e->getMessage()],
                1,
                $started
            );

            throw $e;
        }
    }
}
