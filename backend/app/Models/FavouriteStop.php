<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FavouriteStop extends Model
{
    protected $fillable = ['user_id', 'stop_id', 'arrival_alert_enabled', 'alert_minutes_before'];

    protected function casts(): array
    {
        return [
            'arrival_alert_enabled' => 'boolean',
            'alert_minutes_before' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(Stop::class);
    }
}
