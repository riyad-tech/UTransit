<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RouteStop extends Model
{
    protected $fillable = [
        'route_id',
        'stop_id',
        'stop_order',
        'direction',
        'distance_from_start_km',
        'estimated_minutes_from_start',
        'average_dwell_seconds',
    ];

    protected function casts(): array
    {
        return [
            'stop_order' => 'integer',
            'distance_from_start_km' => 'float',
            'estimated_minutes_from_start' => 'integer',
            'average_dwell_seconds' => 'integer',
        ];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(Stop::class);
    }
}
