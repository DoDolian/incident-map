<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;

class ControlPoint extends Model
{
    use HasFactory, HasSpatial;

    protected $fillable = [
        'check_date', 'district_id', 'zone_type',
        'temperature', 'humidity', 'bites_count', 'location', 'weather_extra'
    ];

    protected $casts = [
        'check_date' => 'date',
        'location' => Point::class,
        'weather_extra' => 'array',
    ];

    public function district()
    {
        return $this->belongsTo(District::class);
    }

    // Получить нулевые точки за период
    public static function getZeroPointsForPeriod(string $zoneType, string $startDate, string $endDate)
    {
        return self::where('zone_type', $zoneType)
            ->whereBetween('check_date', [$startDate, $endDate])
            ->with('district')
            ->get();
    }
}