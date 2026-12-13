<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Bus extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'bus_number',
        'registration_number',
        'name',
        'bus_type',
        'capacity',
        'operational_status',
        'is_demo',
        'notes',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'is_demo' => 'boolean',
            'meta' => 'array',
        ];
    }

    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(Route::class, 'bus_route')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function activeTrip(): HasOne
    {
        return $this->hasOne(Trip::class)->where('status', 'in_progress')->latestOfMany('started_at');
    }

    public function livePosition(): HasOne
    {
        return $this->hasOne(LiveBusPosition::class);
    }

    public function gpsContributions(): HasMany
    {
        return $this->hasMany(GpsContribution::class);
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class)->where('type', 'bus');
    }
}
