<?php

namespace App\Console\Commands;

use App\Services\MoscowParksCatalogService;
use Illuminate\Console\Command;

class ImportMoscowParksCsv extends Command
{
    protected $signature = 'geodata:import-parks-csv
                            {--csv= : Путь к CSV (по умолчанию из config/geodata.php)}
                            {--force : Переимпортировать, даже если GeoJSON уже есть}';

    protected $description = 'Импорт официальных парков Москвы из CSV data.mos.ru (набор 1465)';

    public function handle(): int
    {
        $csvPath = $this->option('csv') ?: MoscowParksCatalogService::csvPath();
        $geoJsonPath = MoscowParksCatalogService::geoJsonPath();

        if (! $this->option('force') && is_file($geoJsonPath)) {
            $this->warn("GeoJSON уже существует: {$geoJsonPath}");
            $this->line('Используйте --force для переимпорта.');

            return self::SUCCESS;
        }

        $this->info('Импорт парков из CSV...');
        $this->line("  CSV: {$csvPath}");

        try {
            $stats = MoscowParksCatalogService::importFromCsv($csvPath);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Метрика', 'Значение'],
            [
                ['Импортировано', $stats['imported']],
                ['Маленькие', $stats['small_parks'] ?? 0],
                ['Исключено', $stats['excluded'] ?? 0],
                ['Пропущено', $stats['skipped']],
                ['Без района', $stats['unresolved']],
                ['GeoJSON', $stats['path']],
            ]
        );

        $this->info('✅ Парки импортированы.');

        return self::SUCCESS;
    }
}
