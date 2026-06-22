<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;

class Incident extends Model
{
    /** @use HasFactory<\Database\Factories\IncidentFactory> */
    use HasFactory, HasSpatial;

    public const MOD_PENDING = 'pending';

    public const MOD_APPROVED = 'approved';

    public const MOD_REJECTED = 'rejected';

    protected $casts = [
        'location' => Point::class,
        'occured_on' => 'datetime',
        'is_infected' => 'boolean',
        'moderated_at' => 'datetime',
    ];

    protected $fillable = [
        'address',
        'anamnesis',
        'location',
        'occured_on',
        'title',
        'temperature_2m',
        'humidity',
        'location_type',
        'district_id',
        'is_infected',
        'disease_type',
        'soil_temperature_6cm',
        'weather_code',
        'created_by',
        'updated_by',
        'moderation_status',
        'moderation_note',
        'moderated_at',
        'moderated_by',
    ];

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(IncidentAuditLog::class);
    }

    public function isVisibleOnPublicMap(): bool
    {
        return $this->moderation_status === self::MOD_APPROVED;
    }
}
