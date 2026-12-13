<?php

namespace App\Events;

use App\Models\LiveBusPosition;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcasts ONLY verified aggregate bus-level position data.
 * Never includes individual student identities or personal coordinates.
 */
class BusPositionUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $position;

    public function __construct(LiveBusPosition $livePosition)
    {
        $livePosition->loadMissing(['bus:id,bus_number,name,is_demo', 'route:id,code,name,color_hex', 'nextStop:id,code,name']);

        $this->position = [
            'bus_id' => $livePosition->bus_id,
            'bus_number' => $livePosition->bus?->bus_number,
            'bus_name' => $livePosition->bus?->name,
            'route_id' => $livePosition->route_id,
            'route_name' => $livePosition->route?->name,
            'route_color' => $livePosition->route?->color_hex,
            'tracking_status' => $livePosition->tracking_status,
            'latitude' => $livePosition->latitude,
            'longitude' => $livePosition->longitude,
            'speed_kmh' => $livePosition->speed_kmh,
            'heading_deg' => $livePosition->heading_deg,
            'confidence_score' => $livePosition->confidence_score,
            'active_contributors_count' => $livePosition->active_contributors_count,
            'next_stop_name' => $livePosition->nextStop?->name,
            'next_stop_eta_minutes' => $livePosition->next_stop_eta_minutes,
            'destination_eta_minutes' => $livePosition->destination_eta_minutes,
            'delay_minutes' => $livePosition->delay_minutes,
            'is_stopped' => $livePosition->is_stopped,
            'current_location_label' => $livePosition->current_location_label,
            'last_gps_at' => $livePosition->last_gps_at?->toIso8601String(),
        ];
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('utransit.live'),
            new Channel('utransit.bus.'.$this->position['bus_id']),
        ];
    }

    public function broadcastAs(): string
    {
        return 'bus.position.updated';
    }
}
