<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PressRelease extends Model
{
    use HasFactory;

    protected $fillable = [
        'district_id', 'risk_score', 'delta', 
        'trigger_type', 'message', 'title', 
        'published', 'published_at', 'extra_data'
    ];

    protected $casts = [
        'risk_score' => 'float',
        'delta' => 'float',
        'published' => 'boolean',
        'published_at' => 'datetime',
        'extra_data' => 'array',
    ];

    public function district()
    {
        return $this->belongsTo(District::class);
    }

    // Получить последние опубликованные
    public static function getRecent(int $limit = 5)
    {
        return self::where('published', true)
            ->orderBy('published_at', 'desc')
            ->limit($limit)
            ->with('district')
            ->get();
    }

    // Проверить, был ли уже релиз для района сегодня
    public static function hasReleaseToday(int $districtId, string $triggerType)
    {
        return self::where('district_id', $districtId)
            ->where('trigger_type', $triggerType)
            ->whereDate('created_at', now()->toDateString())
            ->exists();
    }
}