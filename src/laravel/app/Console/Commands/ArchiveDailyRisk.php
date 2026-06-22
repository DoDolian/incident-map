<?php

namespace App\Console\Commands;

use App\Services\RiskArchiveService;
use App\Services\SystemHealthService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ArchiveDailyRisk extends Command
{
    protected $signature = 'risk:archive-daily
                            {--date= : Дата архива (YYYY-MM-DD), по умолчанию вчера}
                            {--force : Перезаписать существующие записи}
                            {--from-api : Пересчитать через Open-Meteo Archive вместо переноса из district_risks}
                            {--from= : Начало диапазона для пакетного архивирования}
                            {--to= : Конец диапазона}';

    protected $description = 'Архивировать риски: перенос из district_risks; при отсутствии — Open-Meteo Archive';

    public function handle(): int
    {
        $from = $this->option('from');
        $to = $this->option('to');
        $force = (bool) $this->option('force');
        $fromApi = (bool) $this->option('from-api');

        if ($from && $to) {
            return $this->archiveRange($from, $to, $force, $fromApi);
        }

        $started = now();
        $date = $this->option('date')
            ? Carbon::parse($this->option('date'))->toDateString()
            : now()->subDay()->toDateString();

        if (! RiskArchiveService::isTickSeason($date)) {
            $this->warn("Дата {$date} вне сезона активности клещей (1 апр — 1 ноя). Архив не создаётся.");

            return self::SUCCESS;
        }

        $this->info("Архивирование рисков за {$date}...");

        if ($fromApi) {
            $this->line('  Режим: Open-Meteo Archive API...');
            $stats = RiskArchiveService::archiveDateFromApi($date, $force);
        } else {
            $this->line('  Режим: перенос из district_risks (оперативный расчёт)...');
            $stats = RiskArchiveService::archiveDate($date, $force, true);
        }

        $this->newLine();
        $this->info('✅ Готово');
        $this->line("  Дата: {$stats['date']}");

        if (isset($stats['promoted'])) {
            $this->line("  Перенесено из district_risks: {$stats['promoted']}");
        }

        if (isset($stats['skipped_existing']) && $stats['skipped_existing'] > 0) {
            $this->line("  Уже в архиве: {$stats['skipped_existing']}");
        }

        if (isset($stats['operational_count'])) {
            $this->line("  Оперативных записей за дату: {$stats['operational_count']}");
        }

        $this->line('  Районов в архиве: '.($stats['processed'] ?? 0).' / '.($stats['total'] ?? '?'));
        $this->line('  Ошибок: '.($stats['errors'] ?? 0));

        if (! empty($stats['api_requests'])) {
            $this->line("  API-запросов к Open-Meteo: {$stats['api_requests']} (сетка)");
        }

        if (! empty($stats['weather_source'])) {
            $this->line("  Источник: {$stats['weather_source']}");
        }

        if (! empty($stats['failed_districts'])) {
            $this->warn('  Не удалось: '.implode(', ', array_slice($stats['failed_districts'], 0, 10))
                .(count($stats['failed_districts']) > 10 ? '...' : ''));
        }

        $exitCode = ($stats['errors'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
        SystemHealthService::recordArchiveRun($stats, $exitCode, $started);

        return $exitCode;
    }

    private function archiveRange(string $from, string $to, bool $force, bool $fromApi): int
    {
        $this->info("Пакетное архивирование с {$from} по {$to}...");

        if ($fromApi) {
            $summary = ['days' => 0, 'processed' => 0, 'errors' => 0, 'skipped' => 0];

            $start = Carbon::parse($from)->startOfDay();
            $end = Carbon::parse($to)->startOfDay();

            for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                if (! RiskArchiveService::isTickSeason($date)) {
                    $summary['skipped']++;

                    continue;
                }

                $result = RiskArchiveService::archiveDateFromApi($date->toDateString(), $force);
                $summary['days']++;
                $summary['processed'] += $result['processed'] ?? 0;
                $summary['errors'] += $result['errors'] ?? 0;
            }
        } else {
            $summary = RiskArchiveService::archiveRange($from, $to, $force);
        }

        $this->newLine();
        $this->info('✅ Пакетное архивирование завершено');
        $this->line("  Дней сезона: {$summary['days']}");
        $this->line("  Пропущено (вне сезона): {$summary['skipped']}");
        $this->line("  Записей районов: {$summary['processed']}");
        $this->line("  Ошибок: {$summary['errors']}");

        return $summary['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
