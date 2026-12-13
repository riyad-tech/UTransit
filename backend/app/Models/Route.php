<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Route extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'slug',
        'origin_name',
        'destination_name',
        'color_hex',
        'distance_km',
        'estimated_duration_min',
        'geometry_geojson',
        'description',
        'is_active',
        'is_demo',
    ];

    protected function casts(): array
    {
        return [
            'distance_km' => 'float',
            'estimated_duration_min' => 'integer',
            'geometry_geojson' => 'array',
            'is_active' => 'boolean',
            'is_demo' => 'boolean',
        ];
    }

    public function stops(): BelongsToMany
    {
        return $this->belongsToMany(Stop::class, 'route_stops')
            ->withPivot(['stop_order', 'direction', 'distance_from_start_km', 'estimated_minutes_from_start', 'average_dwell_seconds'])
            ->withTimestamps()
            ->orderBy('route_stops.stop_order');
    }

    public function routeStops(): HasMany
    {
        return $this->hasMany(RouteStop::class)->orderBy('stop_order');
    }

    public function buses(): BelongsToMany
    {
        return $this->belongsToMany(Bus::class, 'bus_route')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class)->orderBy('departure_time');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class)->where('type', 'route');
    }
}
