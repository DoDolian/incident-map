<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DistrictRisk extends Model
{
    use HasFactory;

    protected $table = 'district_risks';

    protected $fillable = [
        'district_id', 'date', 'risk_score', 
        'avg_temperature', 'avg_humidity', 'delta',
        'risk_level', 'trigger_type', 'factors'
    ];

    protected $casts = [
        'date' => 'date',
        'risk_score' => 'float',
        'avg_temperature' => 'float',
        'avg_humidity' => 'integer',
        'delta' => 'float',
        'factors' => 'array',
    ];

    public function district()
    {
        return $this->belongsTo(District::class);
    }

    public static function getLevel(float $risk): string
    {
        $thresholds = config('pearson.risk_thresholds', []);

        if ($risk >= ($thresholds['critical'] ?? 0.8)) {
            return 'critical';
        }
        if ($risk >= ($thresholds['high'] ?? 0.5)) {
            return 'high';
        }
        if ($risk >= ($thresholds['moderate'] ?? 0.2)) {
            return 'moderate';
        }

        return 'low';
    }

    public static function getTodayRisks()
    {
        return self::with('district')
            ->where('date', now()->toDateString())
            ->get();
    }

    public static function getMapData()
    {
        return self::getTodayRisks()
            ->map(fn($r) => [
                'district_id' => $r->district_id,
                'district_name' => $r->district->name,
                'risk_score' => $r->risk_score,
                'risk_level' => $r->risk_level ?? self::getLevel($r->risk_score),
                'is_endemic' => $r->district->is_endemic,
                'temperature' => $r->avg_temperature,
                'humidity' => $r->avg_humidity,
                'delta' => $r->delta,
            ]);
    }
}