<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DistrictRiskForecast extends Model
{
    use HasFactory;

    protected $fillable = [
        'district_id',
        'date',
        'risk_score',
        'zone_type',
        'avg_temperature',
        'avg_humidity',
        'delta',
        'risk_level',
        'weather_raw',
        'factors',
        'weather_source',
    ];

    protected $casts = [
        'date' => 'date',
        'risk_score' => 'float',
        'avg_temperature' => 'float',
        'avg_humidity' => 'integer',
        'delta' => 'float',
        'weather_raw' => 'array',
        'factors' => 'array',
    ];

    public function district()
    {
        return $this->belongsTo(District::class);
    }
}
