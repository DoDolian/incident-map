<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;

class District extends Model
{
    use HasFactory, HasSpatial;

    protected $fillable = [
        'name', 'geom', 'population', 'is_endemic', 'endemic_diseases', 'code'
    ];

    protected $casts = [
        'is_endemic' => 'boolean',
        'endemic_diseases' => 'array',
    ];

    public function incidents()
    {
        return $this->hasMany(Incident::class);
    }

    public function controlPoints()
    {
        return $this->hasMany(ControlPoint::class);
    }

    public function risks()
    {
        return $this->hasMany(DistrictRisk::class);
    }

    public function pressReleases()
    {
        return $this->hasMany(PressRelease::class);
    }

    public function getCurrentRiskAttribute()
    {
        return $this->risks()
            ->where('date', now()->toDateString())
            ->first();
    }

    public function getRiskLevelAttribute()
    {
        $risk = $this->current_risk;
        if (!$risk) return 'unknown';
        
        $score = $risk->risk_score;
        if ($score >= 0.8) return 'critical';
        if ($score >= 0.5) return 'high';
        if ($score >= 0.2) return 'moderate';
        return 'low';
    }
}