<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\DistrictRisk;
use App\Models\Incident;
use App\Models\PressRelease;
use App\Services\GeodataService;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class HomeController extends Controller
{
    public function index()
    {
        $alerts = PressRelease::where('published', true)
            ->orderByDesc('published_at')
            ->limit(5)
            ->with('district')
            ->get()
            ->map(fn ($release) => [
                'type' => match ($release->trigger_type) {
                    'high_risk', 'critical' => 'critical',
                    'anomaly', 'endemic' => 'high',
                    default => 'info',
                },
                'title' => $release->title ?? "Район {$release->district->name}",
                'message' => $release->message,
                'time' => $release->published_at?->diffForHumans() ?? 'недавно',
            ]);

        $todayRisks = DistrictRisk::where('date', now()->toDateString())->get();
        $summary = [
            'incidents_count' => Incident::count(),
            'districts_count' => District::count(),
            'high_risk_count' => $todayRisks->filter(fn ($r) => $r->risk_score >= 0.5)->count(),
            'endemic_count' => District::where('is_endemic', true)->count(),
        ];

        $districts = Cache::remember('home.districts_with_centroids', 86400, function () {
            return District::orderBy('name')->get()
                ->map(function (District $district) {
                    $centroid = GeodataService::getDistrictCentroid($district);

                    if (! $centroid) {
                        return null;
                    }

                    return [
                        'id' => $district->id,
                        'name' => $district->name,
                        'lat' => $centroid['lat'],
                        'lon' => $centroid['lon'],
                    ];
                })
                ->filter()
                ->values();
        });

        return Inertia::render('Home', [
            'alerts' => $alerts,
            'districts' => $districts,
            'aboutText' => [
                'title' => 'Клещам.net — мониторинг клещевых инфекций',
                'description' => 'Проект информирует население о рисках заражения клещевыми инфекциями. Мы используем метеоданные, эпидемиологическую статистику и модель корреляции Пирсона для прогноза активности клещей в вашем районе.',
            ],
            'summary' => $summary,
        ]);
    }
}
