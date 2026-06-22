<?php

use App\Http\Controllers\Api\DistrictSummaryController;
use App\Http\Controllers\Api\PointRiskController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\RiskMapController;
use App\Http\Controllers\TickController;
use App\Models\DistrictRisk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$weatherThrottle = ['throttle:weather-api'];

Route::prefix('v1')->group(function () use ($weatherThrottle) {
    Route::get('/health', [HealthController::class, 'index']);

    Route::get('/districts/{district}/summary', [DistrictSummaryController::class, 'show']);

    Route::middleware($weatherThrottle)->prefix('weather')->group(function () {
        Route::get('/tick-forecast/{lat}/{lon}', [TickController::class, 'getForecast']);
    });

    Route::middleware($weatherThrottle)->prefix('map')->group(function () {
        Route::get('/geo-json', [RiskMapController::class, 'geoJson']);
        Route::get('/point-risk', [RiskMapController::class, 'pointRisk']);
        Route::get('/point-weather', [RiskMapController::class, 'pointWeather']);
        Route::get('/reverse-geocode', [RiskMapController::class, 'reverseGeocode']);
    });

    Route::get('/districts-risks', function () {
        return DistrictRisk::getMapData();
    });

    Route::get('/press-releases', function () {
        return \App\Models\PressRelease::getRecent(5);
    });

    Route::get('/tick-risk/{lat}/{lon}/{startDatetime?}/{endDatetime?}', function ($lat, $lon, $startDatetime = null, $endDatetime = null) {
        $startDatetime = request('startDatetime', now()->toIso8601String());
        $endDatetime = request('endDatetime', now()->toIso8601String());
        $risk = App\Services\TickService::getTickRisk($lat, $lon, $startDatetime, $endDatetime);

        return response()->json(['risk' => $risk]);
    });

    Route::get('/risk', [PointRiskController::class, 'getRisk']);

    Route::get('/districts-risk', function (Request $request) {
        $period = $request->get('period', 'today');
        $days = match ($period) {
            'week' => 7,
            'month' => 30,
            default => 0,
        };

        if ($days === 0) {
            return response()->json(DistrictRisk::getMapData());
        }

        $fromDate = now()->subDays($days - 1)->toDateString();

        $risks = DistrictRisk::with('district')
            ->where('date', '>=', $fromDate)
            ->get()
            ->groupBy('district_id')
            ->map(function ($group) {
                $latest = $group->sortByDesc('date')->first();
                $avgRisk = $group->avg('risk_score');

                return [
                    'district_id' => $latest->district_id,
                    'district_name' => $latest->district->name,
                    'risk_score' => round($avgRisk, 3),
                    'latest_risk' => $latest->risk_score,
                    'risk_level' => DistrictRisk::getLevel($avgRisk),
                    'is_endemic' => $latest->district->is_endemic,
                    'temperature' => $latest->avg_temperature,
                    'humidity' => $latest->avg_humidity,
                    'period_days' => $group->count(),
                ];
            })
            ->values();

        return response()->json([
            'period' => $period,
            'from_date' => $fromDate,
            'data' => $risks,
        ]);
    });

    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('auth:sanctum');
});

// Совместимость: старые пути /api/* (без v1) — заголовки Deprecation
Route::middleware(array_merge($weatherThrottle, ['deprecated:/api/v1/weather/tick-forecast/{lat}/{lon}']))
    ->get('/tick-forecast/{lat}/{lon}', [TickController::class, 'getForecast']);

Route::get('/health', [HealthController::class, 'index'])
    ->middleware('deprecated:/api/v1/health');

Route::get('/districts/{district}/summary', [DistrictSummaryController::class, 'show'])
    ->middleware('deprecated:/api/v1/districts/{district}/summary');

Route::middleware(array_merge($weatherThrottle, ['deprecated:/api/v1/map/geo-json']))
    ->get('/map/geo-json', [RiskMapController::class, 'geoJson']);

Route::middleware(array_merge($weatherThrottle, ['deprecated:/api/v1/map/point-risk']))
    ->get('/map/point-risk', [RiskMapController::class, 'pointRisk']);

Route::middleware(array_merge($weatherThrottle, ['deprecated:/api/v1/map/point-weather']))
    ->get('/map/point-weather', [RiskMapController::class, 'pointWeather']);

Route::middleware(array_merge($weatherThrottle, ['deprecated:/api/v1/map/reverse-geocode']))
    ->get('/map/reverse-geocode', [RiskMapController::class, 'reverseGeocode']);

Route::get('/districts-risks', function () {
    return DistrictRisk::getMapData();
})->middleware('deprecated:/api/v1/districts-risks');

Route::get('/press-releases', function () {
    return \App\Models\PressRelease::getRecent(5);
})->middleware('deprecated:/api/v1/press-releases');

Route::get('/tick-risk/{lat}/{lon}/{startDatetime?}/{endDatetime?}', function ($lat, $lon, $startDatetime = null, $endDatetime = null) {
    $startDatetime = request('startDatetime', now()->toIso8601String());
    $endDatetime = request('endDatetime', now()->toIso8601String());
    $risk = App\Services\TickService::getTickRisk($lat, $lon, $startDatetime, $endDatetime);

    return response()->json(['risk' => $risk]);
})->middleware('deprecated:/api/v1/tick-risk/{lat}/{lon}');

Route::get('/risk', [PointRiskController::class, 'getRisk'])
    ->middleware('deprecated:/api/v1/risk');

Route::get('/districts-risk', function (Request $request) {
    $period = $request->get('period', 'today');
    $days = match ($period) {
        'week' => 7,
        'month' => 30,
        default => 0,
    };

    if ($days === 0) {
        return response()->json(DistrictRisk::getMapData());
    }

    $fromDate = now()->subDays($days - 1)->toDateString();

    $risks = DistrictRisk::with('district')
        ->where('date', '>=', $fromDate)
        ->get()
        ->groupBy('district_id')
        ->map(function ($group) {
            $latest = $group->sortByDesc('date')->first();
            $avgRisk = $group->avg('risk_score');

            return [
                'district_id' => $latest->district_id,
                'district_name' => $latest->district->name,
                'risk_score' => round($avgRisk, 3),
                'latest_risk' => $latest->risk_score,
                'risk_level' => DistrictRisk::getLevel($avgRisk),
                'is_endemic' => $latest->district->is_endemic,
                'temperature' => $latest->avg_temperature,
                'humidity' => $latest->avg_humidity,
                'period_days' => $group->count(),
            ];
        })
        ->values();

    return response()->json([
        'period' => $period,
        'from_date' => $fromDate,
        'data' => $risks,
    ]);
})->middleware('deprecated:/api/v1/districts-risk');

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware(['auth:sanctum', 'deprecated:/api/v1/user']);
