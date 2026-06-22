<?php

namespace App\Services;

use App\Models\District;
use App\Models\DistrictRisk;
use App\Models\DistrictRiskArchive;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class RiskArchiveService
{
    /**
     * Сезон активности клещей: 1 апреля — 1 ноября (включительно).
     */
    public static function isTickSeason(Carbon|string $date): bool
    {
        $date = $date instanceof Carbon ? $date : Carbon::parse($date);
        $md = (int) $date->format('md');

        return $md >= 401 && $md <= 1101;
    }

    /**
     * Получить риски за дату: архив → оперативный снимок (district_risks) → опционально Open-Meteo.
     */
    public static function getRisksForDate(Carbon|string $date, bool $buildIfMissing = true): Collection
    {
        $date = ($date instanceof Carbon ? $date->copy() : Carbon::parse($date))->startOfDay();
        $dateString = $date->toDateString();

        if (! self::isTickSeason($date)) {
            return collect();
        }

        $expectedCount = District::count();

        $archived = DistrictRiskArchive::with('district')
            ->where('date', $dateString)
            ->get();

        if ($archived->count() >= $expectedCount) {
            return $archived;
        }

        $operational = DistrictRisk::with('district')
            ->where('date', $dateString)
            ->get();

        if ($operational->count() >= $expectedCount) {
            return $operational;
        }

        if ($archived->isNotEmpty()) {
            return $archived;
        }

        if ($operational->isNotEmpty()) {
            return $operational;
        }

        if (! $buildIfMissing) {
            return collect();
        }

        self::archiveDateFromApi($dateString);

        return DistrictRiskArchive::with('district')
            ->where('date', $dateString)
            ->get();
    }

    /**
     * Перенести оперативный расчёт (district_risks) в архив за дату.
     */
    public static function promoteOperationalDate(string $date, bool $force = false): array
    {
        $dateString = Carbon::parse($date)->toDateString();

        if (! self::isTickSeason($dateString)) {
            return [
                'date' => $dateString,
                'skipped' => true,
                'reason' => 'outside_season',
                'promoted' => 0,
                'skipped_existing' => 0,
                'total' => District::count(),
                'source' => 'operational',
            ];
        }

        $operational = DistrictRisk::with('district')
            ->where('date', $dateString)
            ->get();

        $stats = [
            'date' => $dateString,
            'skipped' => false,
            'promoted' => 0,
            'skipped_existing' => 0,
            'total' => District::count(),
            'operational_count' => $operational->count(),
            'source' => 'operational',
            'weather_source' => 'operational-promoted',
        ];

        if ($operational->isEmpty()) {
            return $stats;
        }

        foreach ($operational as $risk) {
            if (! $force && DistrictRiskArchive::where('district_id', $risk->district_id)
                ->where('date', $dateString)
                ->exists()) {
                $stats['skipped_existing']++;

                continue;
            }

            $district = $risk->district;

            DistrictRiskArchive::updateOrCreate(
                [
                    'district_id' => $risk->district_id,
                    'date' => $dateString,
                ],
                [
                    'risk_score' => $risk->risk_score,
                    'zone_type' => self::resolveZoneType($district),
                    'avg_temperature' => $risk->avg_temperature,
                    'avg_humidity' => $risk->avg_humidity,
                    'delta' => $risk->delta,
                    'risk_level' => $risk->risk_level ?? DistrictRisk::getLevel($risk->risk_score),
                    'weather_raw' => null,
                    'weather_source' => 'operational-promoted',
                    'factors' => $risk->factors,
                ]
            );

            $stats['promoted']++;
        }

        $stats['processed'] = $stats['promoted'] + $stats['skipped_existing'];

        return $stats;
    }

    /**
     * Архив за день: сначала перенос оперативных данных, при отсутствии — Open-Meteo Archive API.
     */
    public static function archiveDate(string $date, bool $force = false, bool $allowApiFallback = true): array
    {
        $promoteStats = self::promoteOperationalDate($date, $force);
        $expectedCount = District::count();

        if (($promoteStats['processed'] ?? 0) >= $expectedCount) {
            return $promoteStats;
        }

        if (! $allowApiFallback) {
            return $promoteStats;
        }

        if (($promoteStats['operational_count'] ?? 0) > 0 && ! $force) {
            return $promoteStats;
        }

        $apiStats = self::archiveDateFromApi($date, $force);

        return array_merge($apiStats, [
            'promoted_before_api' => $promoteStats['promoted'] ?? 0,
        ]);
    }

    /**
     * Рассчитать и сохранить архив за один день через Open-Meteo Archive (бэкфилл).
     */
    public static function archiveDateFromApi(string $date, bool $force = false): array
    {
        $carbon = Carbon::parse($date)->startOfDay();
        $dateString = $carbon->toDateString();

        if (! self::isTickSeason($carbon)) {
            return [
                'date' => $dateString,
                'skipped' => true,
                'reason' => 'outside_season',
                'processed' => 0,
                'errors' => 0,
            ];
        }

        $previousDate = $carbon->copy()->subDay();
        $previousArchives = DistrictRiskArchive::where('date', $previousDate->toDateString())
            ->get()
            ->keyBy('district_id');

        $grid = WeatherGridService::loadGridForDate($dateString, 'archive');
        $gridPointCount = count(WeatherGridService::getActiveAnchors());

        $stats = [
            'date' => $dateString,
            'skipped' => false,
            'processed' => 0,
            'errors' => 0,
            'failed_districts' => [],
            'total' => District::count(),
            'weather_source' => 'grid-idw-archive',
            'grid_points' => count($grid),
            'grid_points_configured' => $gridPointCount,
            'api_requests' => count($grid),
        ];

        if ($grid === []) {
            Log::error('Archive: weather grid empty', ['date' => $dateString]);

            return array_merge($stats, [
                'errors' => $stats['total'],
                'failed_districts' => District::pluck('name')->all(),
                'grid_coverage' => WeatherGridService::evaluateGridCoverage($grid),
            ]);
        }

        $coverage = WeatherGridService::evaluateGridCoverage($grid);
        $stats['grid_coverage'] = $coverage;

        if (! $coverage['sufficient']) {
            Log::warning('Archive: insufficient grid coverage', [
                'date' => $dateString,
                'coverage' => $coverage,
            ]);

            return array_merge($stats, [
                'errors' => $stats['total'],
                'failed_districts' => District::pluck('name')->all(),
                'skipped_reason' => 'insufficient_grid',
            ]);
        }

        foreach (District::all() as $district) {
            if (! $force && DistrictRiskArchive::where('district_id', $district->id)
                ->where('date', $dateString)
                ->exists()) {
                $stats['processed']++;

                continue;
            }

            try {
                $center = GeodataService::getDistrictCentroid($district)
                    ?? ['lat' => 55.75, 'lon' => 37.62];

                $weather = WeatherGridService::getWeatherForPoint(
                    $center['lat'],
                    $center['lon'],
                    $dateString,
                    'archive',
                    $grid
                );

                if (! $weather) {
                    $stats['errors']++;
                    $stats['failed_districts'][] = $district->name;
                    Log::warning('Archive: no interpolated weather', [
                        'district' => $district->name,
                        'date' => $dateString,
                    ]);

                    continue;
                }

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
                $previous = $previousArchives->get($district->id);

                if ($previous) {
                    $delta = $riskData['risk'] - $previous->risk_score;
                }

                DistrictRiskArchive::updateOrCreate(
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
                        'weather_source' => $weather['source'] ?? 'grid-idw-archive',
                        'factors' => [
                            't_score' => $riskData['t_score'],
                            'h_score' => $riskData['h_score'],
                            'k_loc' => $riskData['k_loc'],
                            'k_endemic' => $riskData['k_endemic'],
                            'raw_risk' => $riskData['raw_risk'],
                            'grid_points' => $weather['grid_points'] ?? count($grid),
                        ],
                    ]
                );

                $stats['processed']++;
            } catch (\Exception $e) {
                $stats['errors']++;
                $stats['failed_districts'][] = $district->name;
                Log::error('Archive district error', [
                    'district' => $district->name,
                    'date' => $dateString,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $stats;
    }

    /**
     * Заполнить архив за диапазон дат (только дни сезона).
     */
    public static function archiveRange(string $from, string $to, bool $force = false): array
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();
        $summary = ['days' => 0, 'processed' => 0, 'errors' => 0, 'skipped' => 0];

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            if (! self::isTickSeason($date)) {
                $summary['skipped']++;

                continue;
            }

            $result = self::archiveDate($date->toDateString(), $force, true);
            $summary['days']++;
            $summary['processed'] += $result['processed'] ?? $result['promoted'] ?? 0;
            $summary['errors'] += $result['errors'] ?? 0;
        }

        return $summary;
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
