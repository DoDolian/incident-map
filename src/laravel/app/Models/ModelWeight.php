<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ModelWeight extends Model
{
    use HasFactory;

    protected $fillable = [
        'zone_type', 'w_temp', 'w_hum', 'sample_size',
        'r_temp', 'r_hum', 'last_update', 'metadata',
    ];

    protected $casts = [
        'last_update' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * Полная модель для зоны: веса, корреляции и статистика факторов.
     */
    public static function getModel(string $zoneType): array
    {
        $record = self::where('zone_type', $zoneType)->first();
        $defaults = config("pearson.default_weights.{$zoneType}")
            ?? config('pearson.default_weights.city', ['w_temp' => 0.5, 'w_hum' => 0.5]);

        if (! $record) {
            return [
                'w_temp' => (float) $defaults['w_temp'],
                'w_hum' => (float) $defaults['w_hum'],
                'r_temp' => null,
                'r_hum' => null,
                'factor_stats' => null,
                'sample_size' => 0,
            ];
        }

        return [
            'w_temp' => (float) $record->w_temp,
            'w_hum' => (float) $record->w_hum,
            'r_temp' => $record->r_temp !== null ? (float) $record->r_temp : null,
            'r_hum' => $record->r_hum !== null ? (float) $record->r_hum : null,
            'factor_stats' => $record->metadata['factor_stats'] ?? null,
            'sample_size' => (int) $record->sample_size,
        ];
    }

    /** @deprecated Используйте getModel() */
    public static function getWeights(string $zoneType): array
    {
        $model = self::getModel($zoneType);

        return ['w_temp' => $model['w_temp'], 'w_hum' => $model['w_hum']];
    }
}
