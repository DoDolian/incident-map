<?php

namespace App\Services;

use App\Models\Incident;
use App\Models\IncidentAuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class IncidentAuditService
{
    public static function log(
        Incident $incident,
        string $action,
        ?User $user = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null
    ): void {
        IncidentAuditLog::create([
            'incident_id' => $incident->id,
            'user_id' => $user?->id,
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
        ]);
    }

    public static function snapshot(Incident $incident): array
    {
        return $incident->only([
            'title',
            'anamnesis',
            'address',
            'occured_on',
            'location_type',
            'district_id',
            'moderation_status',
            'temperature_2m',
            'humidity',
        ]);
    }
}
