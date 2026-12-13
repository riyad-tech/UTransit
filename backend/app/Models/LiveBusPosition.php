<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiveBusPosition extends Model
{
    /**
     * Never expose unsnapped raw coordinates publicly; only route-snapped aggregate coordinates are serialized.
     */
    protected $hidden = [
        'raw_latitude',
        'raw_longitude',
    ];

    protected $fillable = [
        'bus_id',
        'route_id',
        'trip_id',
        'tracking_status',
        'latitude',
        'longitude',
        'raw_latitude',
        'raw_longitude',
        'speed_kmh',
        'heading_deg',
        'confidence_score',
        'confidence_breakdown',
        'active_contributors_count',
        'next_stop_id',
        'next_stop_eta_minutes',
        'destination_eta_minutes',
        'delay_minutes',
        'eta_confidence',
        'eta_basis',
        'is_stopped',
        'route_deviation_detected',
        'current_location_label',
        'last_gps_at',
        'calculated_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'raw_latitude' => 'float',
            'raw_longitude' => 'float',
            'speed_kmh' => 'float',
            'heading_deg' => 'float',
            'confidence_score' => 'float',
            'confidence_breakdown' => 'array',
            'active_contributors_count' => 'integer',
            'next_stop_eta_minutes' => 'integer',
            'destination_eta_minutes' => 'integer',
            'delay_minutes' => 'integer',
            'eta_confidence' => 'float',
            'is_stopped' => 'boolean',
            'route_deviation_detected' => 'boolean',
            'last_gps_at' => 'datetime',
            'calculated_at' => 'datetime',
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

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function nextStop(): BelongsTo
    {
        return $this->belongsTo(Stop::class, 'next_stop_id');
    }
}
