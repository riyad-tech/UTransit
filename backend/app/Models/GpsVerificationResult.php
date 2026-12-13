<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GpsVerificationResult extends Model
{
    protected $fillable = [
        'gps_report_id',
        'bus_id',
        'is_valid',
        'is_outlier',
        'is_suspicious',
        'distance_to_route_meters',
        'snapped_latitude',
        'snapped_longitude',
        'computed_speed_kmh',
        'accuracy_score',
        'route_match_score',
        'speed_score',
        'heading_score',
        'overall_report_score',
        'rejection_reasons',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'is_valid' => 'boolean',
            'is_outlier' => 'boolean',
            'is_suspicious' => 'boolean',
            'distance_to_route_meters' => 'float',
            'snapped_latitude' => 'float',
            'snapped_longitude' => 'float',
            'computed_speed_kmh' => 'float',
            'accuracy_score' => 'float',
            'route_match_score' => 'float',
            'speed_score' => 'float',
            'heading_score' => 'float',
            'overall_report_score' => 'float',
            'rejection_reasons' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function gpsReport(): BelongsTo
    {
        return $this->belongsTo(GpsReport::class);
    }

    public function bus(): BelongsTo
    {
        return $this->belongsTo(Bus::class);
    }
}
