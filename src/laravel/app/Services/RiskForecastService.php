<?php



namespace App\Services;



use App\Models\District;

use App\Models\DistrictRisk;

use App\Models\DistrictRiskForecast;

use Carbon\Carbon;

use Illuminate\Support\Collection;

use Illuminate\Support\Facades\Log;



class RiskForecastService

{

    /**

     * Прогноз рисков на дату (кэш в БД, обновление при устаревании).

     */

    public static function getForecastForDate(Carbon|string $date, bool $refresh = false, bool $syncBuild = true): Collection
    {
        $date = ($date instanceof Carbon ? $date->copy() : Carbon::parse($date))->startOfDay();
        $dateString = $date->toDateString();

        if (! self::isForecastableDate($date)) {
            return collect();
        }

        if (! RiskArchiveService::isTickSeason($date)) {
            return collect();
        }

        $existing = DistrictRiskForecast::with('district')
            ->where('date', $dateString)
            ->get();

        $expectedCount = District::count();

        if (! $refresh && $existing->count() >= $expectedCount) {
            $allFresh = $existing->every(
                fn ($row) => self::cacheIsFresh($row->updated_at)
            );

            if ($allFresh) {
                return $existing;
            }
        }

        if (! $syncBuild) {
            return $existing;
        }

        self::buildForecast($dateString, $refresh);

        return DistrictRiskForecast::with('district')
            ->where('date', $dateString)
            ->get();
    }



    public static function isForecastableDate(Carbon|string $date): bool

    {

        $date = ($date instanceof Carbon ? $date->copy() : Carbon::parse($date))->startOfDay();

        $today = now()->startOfDay();



        return $date->gt($today)

            && $date->lte($today->copy()->addDays(7))

            && RiskArchiveService::isTickSeason($date);

    }



    /**

     * Прогноз среднего риска по городу на 7 дней вперёд (для графика в статистике).

     */

    public static function getWeekOutlook(): array

    {

        if (! RiskArchiveService::isTickSeason(now())) {

            return [];

        }



        $days = [];



        for ($i = 0; $i < 7; $i++) {

            $date = now()->addDays($i)->startOfDay();

            $dateString = $date->toDateString();



            if (! RiskArchiveService::isTickSeason($date)) {

                continue;

            }



            if ($i === 0) {
                $avgRisk = DistrictRisk::where('date', $dateString)->avg('risk_score');

                if ($avgRisk === null) {
                    continue;
                }

                $weather = ['temperature' => null, 'humidity' => null];
                $kind = 'today';
            } elseif (self::isForecastableDate($date)) {
                $forecastRows = DistrictRiskForecast::where('date', $dateString)->get();
                $avgRisk = $forecastRows->avg('risk_score');

                if ($avgRisk === null) {
                    continue;
                }

                $weather = [
                    'temperature' => $forecastRows->avg('avg_temperature'),
                    'humidity' => $forecastRows->avg('avg_humidity'),
                ];
                $kind = 'forecast';

            } else {

                continue;

            }



            if ($avgRisk === null && $i === 0) {

                continue;

            }



            $days[] = [

                'date' => $dateString,

                'label' => $date->locale('ru')->isoFormat('dd D MMM'),

                'day_name' => $date->locale('ru')->isoFormat('dddd'),

                'risk' => round((float) $avgRisk, 3),

                'temperature' => $weather['temperature'] ?? null,

                'humidity' => $weather['humidity'] ?? null,

                'kind' => $kind,

            ];

        }



        return $days;

    }



    public static function buildForecast(string $date, bool $force = false, ?callable $onProgress = null): array

    {

        $carbon = Carbon::parse($date)->startOfDay();

        $dateString = $carbon->toDateString();



        if (! RiskArchiveService::isTickSeason($carbon)) {

            return [

                'date' => $dateString,

                'skipped' => true,

                'reason' => 'outside_season',

                'processed' => 0,

                'errors' => 0,

            ];

        }



        $todayRisks = DistrictRisk::where('date', now()->toDateString())

            ->get()

            ->keyBy('district_id');



        $stats = [
            'date' => $dateString,
            'skipped' => false,
            'processed' => 0,
            'errors' => 0,
            'failed_districts' => [],
            'total' => District::count(),
            'weather_source' => 'grid-idw',
        ];

        $grid = WeatherGridService::loadGridForDate($dateString, 'forecast');
        $coverage = WeatherGridService::evaluateGridCoverage($grid);
        $stats['grid_points'] = $coverage['loaded'];
        $stats['grid_points_configured'] = $coverage['configured'];
        $stats['api_requests'] = count($grid);
        $stats['grid_coverage'] = $coverage;

        if (! $coverage['sufficient']) {
            Log::warning('Forecast: insufficient grid coverage', [
                'date' => $dateString,
                'coverage' => $coverage,
            ]);

            return array_merge($stats, [
                'errors' => $stats['total'],
                'failed_districts' => District::pluck('name')->all(),
                'skipped_reason' => 'insufficient_grid',
            ]);
        }

        $districts = District::all();

        foreach ($districts as $index => $district) {

            if (! $force && self::cacheIsFresh(

                DistrictRiskForecast::where('district_id', $district->id)

                    ->where('date', $dateString)

                    ->value('updated_at')

            )) {

                $stats['processed']++;



                if ($onProgress) {

                    $onProgress($district->name, $index + 1, $districts->count(), true);

                }



                continue;

            }



            try {

                $center = GeodataService::getDistrictCentroid($district)

                    ?? ['lat' => 55.75, 'lon' => 37.62];



                $weather = WeatherGridService::getWeatherForPoint(
                    $center['lat'],
                    $center['lon'],
                    $dateString,
                    'forecast',
                    $grid
                );



                if (! $weather) {

                    $stats['errors']++;

                    $stats['failed_districts'][] = $district->name;

                    Log::warning('Forecast: no weather', [

                        'district' => $district->name,

                        'date' => $dateString,

                    ]);



                    continue;

                }



                $stats['weather_source'] = $weather['source'] ?? 'grid-idw';



                $zoneType = self::resolveZoneType($district);

                $riskData = PearsonRiskService::calculateRisk(

                    (float) $weather['temperature'],

                    (float) $weather['humidity'],

                    $zoneType,

                    (bool) $district->is_endemic,

                    [

                        'soil_temperature' => $weather['soil_temperature'] ?? null,

                        'soil_moisture' => $weather['soil_moisture'] ?? null,

                    ]

                );



                $delta = null;

                $todayRisk = $todayRisks->get($district->id);



                if ($todayRisk) {

                    $delta = $riskData['risk'] - $todayRisk->risk_score;

                }



                DistrictRiskForecast::updateOrCreate(

                    [

                        'district_id' => $district->id,

                        'date' => $dateString,

                    ],

                    [

                        'risk_score' => $riskData['risk'],

                        'zone_type' => $zoneType,

                        'avg_temperature' => $weather['temperature'],

                        'avg_humidity' => $weather['humidity'],

                        'delta' => $delta,

                        'risk_level' => DistrictRisk::getLevel($riskData['risk']),

                        'weather_raw' => $weather,

                        'weather_source' => $weather['source'] ?? 'grid-idw',

                        'factors' => [

                            't_score' => $riskData['t_score'],

                            'h_score' => $riskData['h_score'],

                            'k_loc' => $riskData['k_loc'],

                            'k_endemic' => $riskData['k_endemic'],

                            'raw_risk' => $riskData['raw_risk'],

                        ],

                    ]

                );



                $stats['processed']++;



                if ($onProgress) {

                    $onProgress($district->name, $index + 1, $districts->count(), false);

                }

            } catch (\Exception $e) {

                $stats['errors']++;

                $stats['failed_districts'][] = $district->name;

                Log::error('Forecast district error', [

                    'district' => $district->name,

                    'date' => $dateString,

                    'error' => $e->getMessage(),

                ]);

            }

        }



        return $stats;

    }



    private static function cacheIsFresh(mixed $updatedAt): bool

    {

        if (! $updatedAt) {

            return false;

        }



        $updated = $updatedAt instanceof Carbon

            ? $updatedAt

            : Carbon::parse($updatedAt);



        $ttlMinutes = (int) config('risk_archive.forecast_cache_ttl_minutes', 180);



        return $updated->greaterThan(now()->subMinutes($ttlMinutes));

    }



    private static function resolveZoneType(District $district): string

    {

        $parkCount = $district->incidents()

            ->where('location_type', 'nature')

            ->count();



        $totalCount = $district->incidents()->count();



        if ($totalCount > 0 && ($parkCount / $totalCount) > 0.3) {

            return 'nature';

        }



        return 'city';

    }

}


