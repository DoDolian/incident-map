<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreIncidentRequest;
use App\Http\Requests\UpdateIncidentRequest;
use App\Models\Incident;
use App\Services\IncidentAuditService;
use App\Services\LocationClassifier;
use App\Services\ParksMapService;
use App\Services\RiskMapDataService;
use App\Services\WeatherService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class IncidentController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $canModerate = $user?->isAdmin() ?? false;
        $canManage = $user && ($user->isMedicalStaff() || $user->isAdmin());

        $query = Incident::with(['district:id,name']);

        if (self::hasModerationColumn()) {
            $query->with(['creator:id,name']);
        }

        if (self::hasModerationColumn() && ! $canManage) {
            $query->where('moderation_status', Incident::MOD_APPROVED);
        }

        $risks = RiskMapDataService::getTodayRisks();

        return Inertia::render('IncidentIndexMapPage', [
            'incidents' => $query->get(),
            'districts_risks' => $risks,
            'districts_geojson' => RiskMapDataService::buildDistrictsGeoJson($risks),
            'parks_geojson' => ParksMapService::buildGeoJson(),
            'can_moderate' => $canModerate,
        ]);
    }

    public function create()
    {
        $this->authorize('create', Incident::class);

        return Inertia::render('IncidentCreate');
    }

    public function store(StoreIncidentRequest $request)
    {
        $this->authorize('create', Incident::class);

        $validated = $request->validated();
        $user = $request->user();
        $lat = $validated['location'][1];
        $lon = $validated['location'][0];

        $occuredOn = Carbon::parse(
            $validated['occured_date'].' '.sprintf('%02d:00:00', (int) $validated['occured_hour'])
        );

        if ($occuredOn->isFuture()) {
            return back()->withErrors(['occured_date' => 'Дата и время не могут быть в будущем'])->withInput();
        }

        $infection = $validated['infection'];
        $isInfected = $infection !== 'none';
        $diseaseType = $isInfected ? $infection : null;
        $infectionLabel = match ($infection) {
            'encephalitis' => "\u{042D}\u{043D}\u{0446}\u{0435}\u{0444}\u{0430}\u{043B}\u{0438}\u{0442}",
            'borreliosis' => "\u{0411}\u{043E}\u{0440}\u{0440}\u{0435}\u{043B}\u{0438}\u{043E}\u{0437}",
            default => 'без заражения',
        };
        $title = sprintf('Укус — %s (%s)', $infectionLabel, $occuredOn->format('d.m.Y H:i'));

        $locationInfo = LocationClassifier::classify($lat, $lon);
        $districtInfo = LocationClassifier::getDistrict($lat, $lon);
        $weather = $this->resolveWeatherForIncident($lat, $lon, $occuredOn);

        $districtId = $districtInfo['id'] ?? null;
        if (! $districtId && $districtInfo && isset($districtInfo['name'])) {
            $district = \App\Models\District::where('name', $districtInfo['name'])->first();
            $districtId = $district?->id;
        }

        $moderationStatus = $user->isAdmin()
            ? Incident::MOD_APPROVED
            : Incident::MOD_PENDING;

        $payload = [
            'title' => $title,
            'anamnesis' => $validated['anamnesis'] ?? '',
            'address' => $validated['address'] ?? null,
            'occured_on' => $occuredOn,
            'location' => [
                'type' => 'Point',
                'coordinates' => $validated['location'],
            ],
            'location_type' => $locationInfo['type'] ?? null,
            'district_id' => $districtId,
            'is_infected' => $isInfected,
            'disease_type' => $diseaseType,
            'temperature_2m' => $weather['temperature'] ?? null,
            'humidity' => $weather['humidity'] ?? null,
            'soil_temperature_6cm' => $weather['soil_temperature'] ?? null,
            'weather_code' => $weather['weather_code'] ?? null,
        ];

        if (self::hasModerationColumn()) {
            $payload['created_by'] = $user->id;
            $payload['updated_by'] = $user->id;
            $payload['moderation_status'] = $moderationStatus;
            $payload['moderated_at'] = $user->isAdmin() ? now() : null;
            $payload['moderated_by'] = $user->isAdmin() ? $user->id : null;
        }

        $incident = Incident::create($payload);

        if (self::hasModerationColumn()) {
            IncidentAuditService::log(
                $incident,
                'created',
                $user,
                null,
                IncidentAuditService::snapshot($incident),
                $request
            );
        }

        if ($request->wantsJson()) {
            return response()->make('', 201);
        }

        $message = self::hasModerationColumn() && $moderationStatus === Incident::MOD_PENDING
            ? 'Инцидент отправлен на модерацию'
            : 'Инцидент успешно создан';

        return redirect()->route('incidents.index')->with('success', $message);
    }

    public function show(Incident $incident)
    {
        return Inertia::render('IncidentShow', ['incident' => $incident->load('creator', 'auditLogs.user')]);
    }

    public function edit(Incident $incident)
    {
        $this->authorize('update', $incident);

        return Inertia::render('IncidentEdit', ['incident' => $incident]);
    }

    public function update(UpdateIncidentRequest $request, Incident $incident)
    {
        $validated = $request->validated();
        $user = $request->user();
        $before = self::hasModerationColumn()
            ? IncidentAuditService::snapshot($incident)
            : null;

        $lat = $validated['location'][1];
        $lon = $validated['location'][0];

        $locationInfo = LocationClassifier::classify($lat, $lon);
        $weather = $this->resolveWeatherForIncident($lat, $lon, Carbon::parse($validated['occured_on']));

        $updatePayload = [
            'title' => $validated['title'],
            'anamnesis' => $validated['anamnesis'],
            'address' => $validated['address'] ?? $incident->address,
            'occured_on' => $validated['occured_on'],
            'location' => [
                'type' => 'Point',
                'coordinates' => $validated['location'],
            ],
            'location_type' => $locationInfo['type'] ?? $incident->location_type,
            'temperature_2m' => $weather['temperature'] ?? $incident->temperature_2m,
            'humidity' => $weather['humidity'] ?? $incident->humidity,
            'soil_temperature_6cm' => $weather['soil_temperature'] ?? $incident->soil_temperature_6cm,
            'weather_code' => $weather['weather_code'] ?? $incident->weather_code,
        ];

        if (self::hasModerationColumn()) {
            $updatePayload['updated_by'] = $user->id;
        }

        $incident->update($updatePayload);

        if (self::hasModerationColumn()) {
            IncidentAuditService::log(
                $incident,
                'updated',
                $user,
                $before,
                IncidentAuditService::snapshot($incident->fresh()),
                $request
            );
        }

        if ($request->wantsJson()) {
            return response()->noContent();
        }

        return redirect()->route('incidents.index')
            ->with('success', 'Инцидент обновлён');
    }

    public function destroy(Incident $incident)
    {
        $this->authorize('delete', $incident);

        if (self::hasModerationColumn()) {
            IncidentAuditService::log(
                $incident,
                'deleted',
                request()->user(),
                IncidentAuditService::snapshot($incident),
                null,
                request()
            );
        }

        $incident->delete();

        if (request()->wantsJson()) {
            return response()->noContent();
        }

        return redirect()->route('incidents.index')
            ->with('success', 'Инцидент удалён');
    }

    private function resolveWeatherForIncident(float $lat, float $lon, Carbon $occuredOn): ?array
    {
        $date = $occuredOn->toDateString();

        if ($occuredOn->lt(now()->startOfDay())) {
            return WeatherService::fetchHistoricalDaily($lat, $lon, $date)
                ?? WeatherService::fetchCurrent($lat, $lon);
        }

        return WeatherService::fetchCurrent($lat, $lon);
    }

    private static function hasModerationColumn(): bool
    {
        static $hasColumn = null;

        if ($hasColumn === null) {
            $hasColumn = Schema::hasColumn('incidents', 'moderation_status');
        }

        return $hasColumn;
    }
}
