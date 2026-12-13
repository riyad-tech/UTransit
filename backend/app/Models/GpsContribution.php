<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GpsContribution extends Model
{
    protected $fillable = [
        'user_id',
        'bus_id',
        'trip_id',
        'device_hash',
        'platform',
        'status',
        'confirmed_on_bus',
        'consent_accepted_at',
        'started_at',
        'stopped_at',
        'stop_reason',
        'reports_count',
        'last_report_at',
    ];

    protected $hidden = ['device_hash'];

    protected function casts(): array
    {
        return [
            'confirmed_on_bus' => 'boolean',
            'consent_accepted_at' => 'datetime',
            'started_at' => 'datetime',
            'stopped_at' => 'datetime',
            'last_report_at' => 'datetime',
            'reports_count' => 'integer',
        ];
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

    public function reports(): HasMany
    {
        return $this->hasMany(GpsReport::class, 'contribution_id');
    }
}
