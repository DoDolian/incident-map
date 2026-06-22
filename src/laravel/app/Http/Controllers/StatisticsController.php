<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\DistrictRisk;
use App\Services\GeodataService;
use App\Services\MoscowParksCatalogService;
use App\Services\PearsonRiskService;
use App\Services\RiskArchiveService;
use App\Services\RiskForecastService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StatisticsController extends Controller
{
    public function index(Request $request)
    {
        $ctx = $this->resolveDateContext($request);
        $date = $ctx['date'];

        if ($ctx['needsLongRun'] ?? false) {
            set_time_limit(600);
        }

        $risks = $ctx['outsideSeason']
            ? collect()
            : match ($ctx['mode']) {
                'archive' => RiskArchiveService::getRisksForDate($date, false),
                'forecast' => RiskForecastService::getForecastForDate($date, false, false),
                default => DistrictRisk::with('district')->where('date', $date)->get(),
            };

        $risksByDistrict = $risks->keyBy(fn ($risk) => $risk->district->name);

        $districtsData = $risks->map(function ($risk) {
            $district = $risk->district;
            $diseaseRisks = $this->diseaseRisks($district, $risk->risk_score);

            return [
                'district' => $district->name,
                'risk' => $risk->risk_score,
                'is_endemic' => $district->is_endemic,
                'borreliosis' => $diseaseRisks['borreliosis'],
                'encephalitis' => $diseaseRisks['encephalitis'],
                'borreliosis_risk' => $diseaseRisks['borreliosis_risk'],
                'encephalitis_risk' => $diseaseRisks['encephalitis_risk'],
                'temperature' => $risk->avg_temperature,
                'humidity' => $risk->avg_humidity,
                'delta' => $risk->delta,
            ];
        })->values();

        $seasonYear = now()->year;
        if (now()->month >= 11 && now()->day > 1) {
            $seasonYear = now()->year + 1;
        }

        return Inertia::render('Statistics', [
            'districtsData' => $districtsData,
            'parksData' => $this->buildParksData($risksByDistrict),
            'date' => $ctx['dateKey'],
            'pickedDate' => $ctx['pickedDate'] ?? null,
            'dateLabel' => $ctx['dateLabel'],
            'resolvedDate' => $date,
            'isArchive' => $ctx['mode'] === 'archive',
            'isForecast' => $ctx['mode'] === 'forecast',
            'outsideSeason' => $ctx['outsideSeason'],
            'seasonRange' => [
                'min' => "{$seasonYear}-04-01",
                'max' => "{$seasonYear}-11-01",
            ],
        ]);
    }

    private function resolveDateContext(Request $request): array
    {
        $pickedDate = $request->get('picked_date');
        $dateKey = $request->get('date', 'today');
        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        if ($pickedDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $pickedDate)) {
            $date = Carbon::parse($pickedDate)->toDateString();
            $carbon = Carbon::parse($date);

            if ($date === $today) {
                return $this->ctx($date, 'today', 'Сегодня', 'live', false, false);
            }

            if ($date === $tomorrow) {
                return $this->ctx($date, 'tomorrow', 'Завтра', 'forecast', true, false);
            }

            if ($carbon->lt(now()->startOfDay())) {
                $outside = ! RiskArchiveService::isTickSeason($date);

                return $this->ctx(
                    $date,
                    'picked',
                    $carbon->locale('ru')->isoFormat('D MMMM YYYY'),
                    'archive',
                    ! $outside,
                    $outside
                );
            }

            if (RiskForecastService::isForecastableDate($date)) {
                return $this->ctx(
                    $date,
                    'picked',
                    $carbon->locale('ru')->isoFormat('D MMMM YYYY'),
                    'forecast',
                    true,
                    false
                );
            }

            return $this->ctx($date, 'picked', $carbon->locale('ru')->isoFormat('D MMMM YYYY'), 'live', false, true);
        }

        $date = match ($dateKey) {
            'yesterday' => now()->subDay()->toDateString(),
            'tomorrow' => $tomorrow,
            default => $today,
        };

        $mode = match ($dateKey) {
            'yesterday' => 'archive',
            'tomorrow' => 'forecast',
            default => 'live',
        };

        $outside = in_array($dateKey, ['yesterday', 'tomorrow'], true)
            && ! RiskArchiveService::isTickSeason($date);

        $label = match ($dateKey) {
            'yesterday' => 'Вчера',
            'tomorrow' => 'Завтра',
            default => 'Сегодня',
        };

        return $this->ctx($date, $dateKey, $label, $mode, in_array($mode, ['archive', 'forecast'], true), $outside);
    }

    private function ctx(
        string $date,
        string $dateKey,
        string $label,
        string $mode,
        bool $needsLongRun,
        bool $outsideSeason
    ): array {
        return [
            'date' => $date,
            'dateKey' => $dateKey,
            'pickedDate' => $dateKey === 'picked' ? $date : null,
            'dateLabel' => $label,
            'mode' => $outsideSeason ? 'none' : $mode,
            'needsLongRun' => $needsLongRun && ! $outsideSeason,
            'outsideSeason' => $outsideSeason,
        ];
    }

    private function buildParksData($risksByDistrict): array
    {
        $parks = [];

        foreach (MoscowParksCatalogService::getEntries() as $entry) {
            $parkName = $entry['name'] ?? 'Парк';

            if (! $this->isStatisticsParkName($parkName)) {
                continue;
            }

            $districtName = GeodataService::normalizeDistrictName($entry['district'] ?? null);

            if (! $districtName) {
                continue;
            }

            $districtRisk = $risksByDistrict->get($districtName);

            if (! $districtRisk || $districtRisk->avg_temperature === null || $districtRisk->avg_humidity === null) {
                continue;
            }

            $district = $districtRisk->district;

            $riskData = PearsonRiskService::calculateRisk(
                (float) $districtRisk->avg_temperature,
                (float) $districtRisk->avg_humidity,
                'nature',
                (bool) $district->is_endemic,
                [
                    'soil_temperature' => $districtRisk->soil_temperature ?? null,
                    'soil_moisture' => $districtRisk->soil_moisture ?? null,
                ]
            );

            $diseaseRisks = $this->diseaseRisks($district, $riskData['risk']);

            $parks[] = [
                'park' => $parkName,
                'district' => $districtName,
                'risk' => $riskData['risk'],
                'is_endemic' => $district->is_endemic,
                'borreliosis' => $diseaseRisks['borreliosis'],
                'encephalitis' => $diseaseRisks['encephalitis'],
                'borreliosis_risk' => $diseaseRisks['borreliosis_risk'],
                'encephalitis_risk' => $diseaseRisks['encephalitis_risk'],
            ];
        }

        return collect($parks)->sortByDesc('risk')->values()->all();
    }

    private function isStatisticsParkName(string $name): bool
    {
        return (bool) preg_match('/парк|кладбищ|лес/ui', $name);
    }

    private function diseaseRisks(District $district, float $biteRisk): array
    {
        $diseases = $district->endemic_diseases ?? [];

        if (is_string($diseases)) {
            $diseases = array_filter(array_map('trim', explode(',', $diseases)));
        }

        $hasBorreliosis = $district->is_endemic && in_array('borreliosis', $diseases, true);
        $hasEncephalitis = $district->is_endemic && in_array('encephalitis', $diseases, true);

        $borreliosis = $hasBorreliosis ? 0.40 : 0.05;
        $encephalitis = $hasEncephalitis ? 0.15 : 0.02;

        return [
            'borreliosis' => $borreliosis,
            'encephalitis' => $encephalitis,
            'borreliosis_risk' => round($borreliosis * 100).'%',
            'encephalitis_risk' => round($encephalitis * 100).'%',
        ];
    }
}
