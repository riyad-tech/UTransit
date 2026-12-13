<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Private raw GPS report submitted by a consenting passenger.
 * NEVER expose raw student GPS coordinates on public endpoints.
 */
class GpsReport extends Model
{
    protected $fillable = [
        'contribution_id',
        'user_id',
        'bus_id',
        'trip_id',
        'device_hash',
        'latitude',
        'longitude',
        'accuracy_meters',
        'speed_kmh',
        'heading_deg',
        'battery_level',
        'reported_at',
        'received_at',
        'is_processed',
    ];

    protected $hidden = ['device_hash'];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_meters' => 'float',
            'speed_kmh' => 'float',
            'heading_deg' => 'float',
            'battery_level' => 'integer',
            'reported_at' => 'datetime',
            'received_at' => 'datetime',
            'is_processed' => 'boolean',
        ];
    }

    public function contribution(): BelongsTo
    {
        return $this->belongsTo(GpsContribution::class, 'contribution_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bus(): BelongsTo
    {
        return $this->belongsTo(Bus::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function verification(): HasOne
    {
        return $this->hasOne(GpsVerificationResult::class);
    }
}
