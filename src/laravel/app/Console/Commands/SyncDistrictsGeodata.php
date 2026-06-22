<?php

namespace App\Console\Commands;

use App\Models\District;
use App\Services\GeodataService;
use App\Services\MoscowParksCatalogService;
use App\Services\OverpassService;
use Illuminate\Console\Command;

class SyncDistrictsGeodata extends Command
{
    protected $signature = 'geodata:sync
                            {--force : Перезагрузить GeoJSON с GIS-Lab}
                            {--with-ao : Загрузить 12 административных округов}
                            {--fetch-parks : Дополнить парки через Overpass для районов без конфига}';

    protected $description = 'Синхронизировать границы 146 районов Москвы (GIS-Lab) и БД';

    public function handle(): int
    {
        $this->info('Загрузка GeoJSON муниципальных образований Москвы...');
        $this->line('  Источник: '.config('geodata.moscow_municipal_geojson_url'));

        $geoJson = GeodataService::downloadMunicipalGeoJson($this->option('force'));

        if (! $geoJson) {
            $this->error('Не удалось загрузить GeoJSON');

            return self::FAILURE;
        }

        $featureCount = count($geoJson['features'] ?? []);
        $this->info("  Получено объектов: {$featureCount}");

        $this->info('Синхронизация таблицы districts...');
        $stats = GeodataService::syncDistrictsFromGeoJson($geoJson);

        $this->applyEndemicFlags();

        $this->table(
            ['Метрика', 'Значение'],
            collect($stats)->map(fn ($v, $k) => [$k, $v])->values()->all()
        );

        if ($this->option('with-ao')) {
            $this->info('Загрузка административных округов (12)...');
            $ao = GeodataService::downloadAdminOkrugGeoJson($this->option('force'));
            $this->info($ao ? '  ao.geojson сохранён' : '  ao.geojson не загружен');
        }

        if ($this->option('fetch-parks')) {
            $this->fetchMissingParks();
        }

        $this->newLine();
        $this->info('✅ Геоданные синхронизированы.');
        $this->line('Файл: '.config('geodata.local_paths.municipal'));

        return self::SUCCESS;
    }

    private function applyEndemicFlags(): void
    {
        $endemic = config('endemic_districts', []);

        foreach ($endemic as $name => $diseases) {
            District::where('name', $name)->update([
                'is_endemic' => true,
                'endemic_diseases' => $diseases,
            ]);
        }

        $this->info('  Эндемичность: '.count($endemic).' районов');
    }

    private function fetchMissingParks(): void
    {
        $configured = array_keys(MoscowParksCatalogService::getPrimaryByDistrict());
        $districts = District::all();
        $found = 0;

        foreach ($districts as $district) {
            if (in_array($district->name, $configured, true)) {
                continue;
            }

            $bbox = GeodataService::getDistrictBbox($district);
            if (! $bbox) {
                continue;
            }

            $park = OverpassService::findLargestParkInBbox(
                $bbox['south'],
                $bbox['west'],
                $bbox['north'],
                $bbox['east']
            );

            if ($park) {
                $this->line("  {$district->name}: {$park['name']} ({$park['lat']}, {$park['lon']})");
                $found++;
            }

            usleep(300000);
        }

        $this->info("  Overpass: найдено парков для {$found} районов (добавьте в config/moscow_parks.php)");
    }
}
