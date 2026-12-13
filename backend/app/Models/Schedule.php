<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Schedule extends Model
{
    protected $fillable = [
        'route_id',
        'bus_id',
        'direction',
        'departure_time',
        'arrival_time',
        'days_of_week',
        'effective_from',
        'effective_until',
        'is_holiday_schedule',
        'is_active',
        'is_demo',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'days_of_week' => 'array',
            'effective_from' => 'date',
            'effective_until' => 'date',
            'is_holiday_schedule' => 'boolean',
            'is_active' => 'boolean',
            'is_demo' => 'boolean',
        ];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function bus(): BelongsTo
    {
        return $this->belongsTo(Bus::class);
    }
}
