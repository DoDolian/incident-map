<?php

namespace App\Console\Commands;

use App\Models\ControlPoint;
use App\Models\District;
use App\Models\Incident;
use App\Services\GeodataService;
use App\Services\MoscowParksService;
use App\Services\WeatherService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use MatanYadaev\EloquentSpatial\Enums\Srid;
use MatanYadaev\EloquentSpatial\Objects\Point;

class GenerateControlPoints extends Command
{
    protected $signature = 'control-points:generate {--force : Принудительная генерация}';
    protected $description = 'Сгенерировать нулевые контрольные точки';

    public function handle()
    {
        $this->info('Генерация контрольных точек...');
        
        $districts = District::all();
        $today = now()->toDateString();
        
        $stats = ['total' => 0, 'created' => 0, 'skipped' => 0, 'errors' => 0];
        
        foreach ($districts as $district) {
            // Природная точка (парк)
            $stats['total']++;
            if ($this->generatePoint($district, 'nature', $today)) {
                $stats['created']++;
            } else {
                $stats['skipped']++;
            }
            
            // Городская точка (центр района)
            $stats['total']++;
            if ($this->generatePoint($district, 'city', $today)) {
                $stats['created']++;
            } else {
                $stats['skipped']++;
            }
        }
        
        $this->newLine();
        $this->info("✅ Генерация завершена!");
        $this->info("📊 Статистика:");
        $this->info("  - Всего точек: {$stats['total']}");
        $this->info("  - Создано: {$stats['created']}");
        $this->info("  - Пропущено (были укусы): {$stats['skipped']}");
        $this->info("  - Ошибок: {$stats['errors']}");
    }
    
    private function generatePoint(District $district, string $zoneType, string $date): bool
    {
        try {
            // Проверяем, были ли уже реальные укусы в этом районе сегодня
            $hasBites = Incident::where('district_id', $district->id)
                ->whereDate('occured_on', $date)
                ->exists();
            
            if ($hasBites && $zoneType === 'nature') {
                $this->line("  {$district->name} ({$zoneType}): пропущено (были укусы)");
                return false;
            }
            
            $coordinates = $this->getCoordinatesForZone($district, $zoneType);
            
            if (!$coordinates) {
                $this->warn("  {$district->name} ({$zoneType}): нет координат");
                return false;
            }
            
            $weather = $this->fetchWeather($coordinates['lat'], $coordinates['lon']);
            
            if (!$weather) {
                $this->warn("  {$district->name} ({$zoneType}): нет погоды");
                return false;
            }
            
            ControlPoint::updateOrCreate(
                [
                    'check_date' => $date,
                    'district_id' => $district->id,
                    'zone_type' => $zoneType
                ],
                [
                    'temperature' => $weather['temperature'],
                    'humidity' => $weather['humidity'],
                    'bites_count' => 0,
                    'location' => new Point($coordinates['lat'], $coordinates['lon'], Srid::WGS84),
                    'weather_extra' => [
                        'wind_speed' => $weather['wind_speed'] ?? null,
                        'weather_code' => $weather['weather_code'] ?? null,
                    ]
                ]
            );
            
            $this->line("  {$district->name} ({$zoneType}): создана нулевая точка");
            return true;
            
        } catch (\Exception $e) {
            $this->error("  Ошибка для {$district->name} ({$zoneType}): {$e->getMessage()}");
            Log::error('GenerateControlPoints error', [
                'district' => $district->name,
                'zone' => $zoneType,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    private function fetchWeather(float $lat, float $lon): ?array
    {
        try {
            $weather = WeatherService::fetchCurrent($lat, $lon);

            if (! $weather) {
                return null;
            }

            return [
                'temperature' => $weather['temperature'] ?? 0,
                'humidity' => $weather['humidity'] ?? 65,
                'wind_speed' => $weather['wind_speed'] ?? 0,
                'weather_code' => $weather['weather_code'] ?? 0,
            ];
        } catch (\Exception $e) {
            Log::error('Weather fetch error', [
                'lat' => $lat,
                'lon' => $lon,
                'error' => $e->getMessage()
            ]);
        }

        return null;
    }
    
    private function getCoordinatesForZone($district, string $zoneType): ?array
    {
        if ($zoneType === 'nature') {
            return MoscowParksService::getNaturePoint($district);
        }

        return MoscowParksService::getCityPoint($district);
    }

    private function getDistrictCenter($district): ?array
    {
        return GeodataService::getDistrictCentroid($district);
    }
}