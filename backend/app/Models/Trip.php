<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trip extends Model
{
    protected $fillable = [
        'bus_id',
        'route_id',
        'schedule_id',
        'direction',
        'status',
        'scheduled_departure_at',
        'actual_departure_at',
        'started_at',
        'ended_at',
        'delay_minutes',
        'distance_covered_km',
        'total_gps_reports',
        'unique_contributors',
        'is_demo',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_departure_at' => 'datetime',
            'actual_departure_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'delay_minutes' => 'integer',
            'distance_covered_km' => 'float',
            'total_gps_reports' => 'integer',
            'unique_contributors' => 'integer',
            'is_demo' => 'boolean',
        ];
    }

    public function bus(): BelongsTo
    {
        return $this->belongsTo(Bus::class);
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function gpsContributions(): HasMany
    {
        return $this->hasMany(GpsContribution::class);
    }
}
