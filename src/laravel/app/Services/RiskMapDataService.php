<?php

namespace App\Services;

use App\Models\District;
use App\Models\DistrictRisk;
use App\Services\GeodataService;

class RiskMapDataService
{
    public static function getTodayRisks()
    {
        $today = now()->toDateString();

        return DistrictRisk::with('district')
            ->where('date', $today)
            ->get()
            ->map(fn ($risk) => [
                'district_id' => $risk->district_id,
                'district_name' => $risk->district->name,
                'risk_score' => $risk->risk_score,
                'risk_level' => $risk->risk_level ?? DistrictRisk::getLevel($risk->risk_score),
                'is_endemic' => $risk->district->is_endemic,
                'endemic_diseases' => $risk->district->endemic_diseases,
                'temperature' => $risk->avg_temperature,
                'humidity' => $risk->avg_humidity,
                'delta' => $risk->delta,
            ]);
    }

    public static function buildDistrictsGeoJson($risks): ?array
    {
        $geoJson = self::loadDistrictsGeoJson();

        if (! $geoJson) {
            return null;
        }

        return GeodataService::enrichGeoJsonWithRisks($geoJson, $risks->keyBy('district_name'));
    }

    public static function getStatistics(): array
    {
        $today = now()->toDateString();
        $risks = DistrictRisk::where('date', $today)->get();

        return [
            'total_districts' => $risks->count(),
            'high_risk_count' => $risks->filter(fn ($r) => $r->risk_score >= 0.5)->count(),
            'critical_risk_count' => $risks->filter(fn ($r) => $r->risk_score >= 0.8)->count(),
            'endemic_districts' => District::where('is_endemic', true)->count(),
            'avg_risk' => $risks->avg('risk_score') ?? 0,
            'max_risk' => $risks->max('risk_score') ?? 0,
        ];
    }

    public static function loadDistrictsGeoJson(): ?array
    {
        return GeodataService::loadLocalGeoJson();
    }
}
