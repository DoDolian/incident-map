<?php

use App\Http\Middleware\AddDeprecationHeaders;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureUserNotBlocked;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RoleMiddleware;
use App\Jobs\ArchiveDailyRiskJob;
use App\Jobs\CalculateDailyRiskJob;
use App\Jobs\ForecastDailyRiskJob;
use App\Services\RiskArchiveService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->job(new ArchiveDailyRiskJob)
            ->dailyAt('04:00')
            ->when(fn () => RiskArchiveService::isTickSeason(now()->subDay()))
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/risk_archive.log'));

        $schedule->job(new CalculateDailyRiskJob)
            ->dailyAt('04:05')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/risk_calculation.log'));

        $schedule->job(new ForecastDailyRiskJob)
            ->cron('0 */3 * * *')
            ->when(fn () => RiskArchiveService::isTickSeason(now()->addDay()))
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/risk_forecast.log'));

        $schedule->command('control-points:generate')
            ->dailyAt('03:00')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/control_points.log'));

        $schedule->command('pearson:train')
            ->weeklyOn(7, '23:00')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/pearson_training.log'));

        $schedule->command('press:send')
            ->dailyAt('09:00')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/press_releases.log'));
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            HandleInertiaRequests::class,
            EnsureUserNotBlocked::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'admin' => EnsureAdmin::class,
            'not_blocked' => EnsureUserNotBlocked::class,
            'deprecated' => AddDeprecationHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
