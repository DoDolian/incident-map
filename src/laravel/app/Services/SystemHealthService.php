<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class SystemHealthService
{
    private const PREFIX = 'system_health.';

    private const SCHEDULER_LOG_PATH = 'logs/risk_calculation.log';

    private const SCHEDULER_STALE_HOURS = 25;

    public static function record(string $task, array $payload): void
    {
        Cache::put(self::PREFIX.$task, array_merge($payload, [
            'task' => $task,
            'recorded_at' => now()->toIso8601String(),
        ]), now()->addDays(60));
    }

    public static function getAll(): array
    {
        $tasks = [
            'risk_calculate' => 'Расчёт рисков (сегодня)',
            'risk_archive' => 'Архив (вчера)',
            'risk_forecast' => 'Прогноз (завтра)',
            'queue' => 'Очередь задач',
            'scheduler' => 'Планировщик (risk_calculation.log)',
        ];

        $result = [];

        foreach ($tasks as $key => $label) {
            if ($key === 'scheduler') {
                $result[] = self::schedulerLogStatus($label);

                continue;
            }

            $data = Cache::get(self::PREFIX.$key, []);
            $result[] = [
                'key' => $key,
                'label' => $label,
                'status' => $data['status'] ?? 'unknown',
                'last_run' => $data['last_run'] ?? null,
                'message' => $data['message'] ?? 'Нет данных о последнем запуске',
                'meta' => $data['meta'] ?? [],
            ];
        }

        return $result;
    }

    public static function summary(): array
    {
        $all = self::getAll();
        $ok = collect($all)->where('status', 'success')->count();
        $failed = collect($all)->where('status', 'failed')->count();
        $schedulerStale = collect($all)->firstWhere('key', 'scheduler')['status'] === 'failed';

        return [
            'tasks' => $all,
            'healthy' => $failed === 0 && $ok > 0,
            'ok_count' => $ok,
            'failed_count' => $failed,
            'scheduler_stale' => $schedulerStale,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    public static function schedulerLogStatus(?string $label = null): array
    {
        $path = storage_path(self::SCHEDULER_LOG_PATH);

        if (! is_file($path)) {
            return [
                'key' => 'scheduler',
                'label' => $label ?? 'Планировщик (risk_calculation.log)',
                'status' => 'unknown',
                'last_run' => null,
                'message' => 'Файл risk_calculation.log не найден — проверьте контейнер project-scheduler',
                'meta' => ['log_path' => $path],
            ];
        }

        $mtime = filemtime($path);
        $lastRun = date(\DateTimeInterface::ATOM, $mtime);
        $hoursAgo = (time() - $mtime) / 3600;
        $stale = $hoursAgo > self::SCHEDULER_STALE_HOURS;

        return [
            'key' => 'scheduler',
            'label' => $label ?? 'Планировщик (risk_calculation.log)',
            'status' => $stale ? 'failed' : 'success',
            'last_run' => $lastRun,
            'message' => $stale
                ? sprintf(
                    'risk_calculation.log не обновлялся %.0f ч (порог %d ч)',
                    $hoursAgo,
                    self::SCHEDULER_STALE_HOURS
                )
                : sprintf('Лог обновлён %.0f ч назад', $hoursAgo),
            'meta' => [
                'log_path' => $path,
                'hours_since_update' => round($hoursAgo, 1),
                'stale_threshold_hours' => self::SCHEDULER_STALE_HOURS,
            ],
        ];
    }

    public static function recordArchiveRun(array $stats, int $exitCode, \DateTimeInterface $started): void
    {
        $coverage = $stats['grid_coverage'] ?? [];
        $message = $exitCode === 0
            ? ($coverage['message'] ?? 'Архив обновлён')
            : (($stats['skipped_reason'] ?? 'insufficient_grid') === 'insufficient_grid'
                ? ($coverage['message'] ?? 'Недостаточно точек сетки')
                : 'Ошибка архивирования');

        self::record('risk_archive', [
            'status' => $exitCode === 0 ? 'success' : 'failed',
            'last_run' => $started->format(\DateTimeInterface::ATOM),
            'message' => $message,
            'meta' => [
                'date' => $stats['date'] ?? null,
                'processed' => $stats['processed'] ?? null,
                'total' => $stats['total'] ?? null,
                'errors' => $stats['errors'] ?? null,
                'grid_points' => $stats['grid_points'] ?? ($coverage['loaded'] ?? null),
                'grid_points_configured' => $stats['grid_points_configured'] ?? ($coverage['configured'] ?? null),
                'api_requests' => $stats['api_requests'] ?? null,
                'weather_source' => $stats['weather_source'] ?? null,
                'skipped_reason' => $stats['skipped_reason'] ?? null,
            ],
        ]);
    }
}
