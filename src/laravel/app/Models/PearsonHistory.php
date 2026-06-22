<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PearsonHistory extends Model
{
    protected $fillable = [
        'zone_type', 'w_temp', 'w_hum', 'r_temp', 
        'r_hum', 'sample_size', 'calculated_at', 'metadata'
    ];

    protected $casts = [
        'metadata' => 'array',
        'calculated_at' => 'date',
    ];

    // Получить последнюю запись для зоны
    public static function getLastForZone(string $zoneType)
    {
        return self::where('zone_type', $zoneType)
            ->orderBy('calculated_at', 'desc')
            ->first();
    }

    // Получить историю изменения весов
    public static function getHistory(string $zoneType, int $limit = 30)
    {
        return self::where('zone_type', $zoneType)
            ->orderBy('calculated_at', 'desc')
            ->limit($limit)
            ->get();
    }
}