<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\FavouriteBus;
use App\Models\FavouriteRoute;
use App\Models\FavouriteStop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FavouriteController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->success([
            'buses' => FavouriteBus::with(['bus.livePosition.nextStop', 'bus.routes:id,code,name,color_hex'])
                ->where('user_id', $user->id)
                ->get(),
            'routes' => FavouriteRoute::with(['route.stops'])
                ->where('user_id', $user->id)
                ->get(),
            'stops' => FavouriteStop::with('stop')
                ->where('user_id', $user->id)
                ->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['bus', 'route', 'stop'])],
            'target_id' => ['required', 'integer'],
            'arrival_alert_enabled' => ['sometimes', 'boolean'],
            'alert_minutes_before' => ['sometimes', 'integer', 'min:1', 'max:60'],
        ]);

        $userId = $request->user()->id;

        if ($validated['type'] === 'bus') {
            $request->validate(['target_id' => ['exists:buses,id']]);
            $fav = FavouriteBus::updateOrCreate(
                ['user_id' => $userId, 'bus_id' => $validated['target_id']],
                [
                    'arrival_alert_enabled' => $validated['arrival_alert_enabled'] ?? true,
                    'alert_minutes_before' => $validated['alert_minutes_before'] ?? 10,
                ]
            );

            return $this->success($fav->load('bus'), 'Bus saved to favourites.', 201);
        }

        if ($validated['type'] === 'route') {
            $request->validate(['target_id' => ['exists:routes,id']]);
            $fav = FavouriteRoute::firstOrCreate([
                'user_id' => $userId,
                'route_id' => $validated['target_id'],
            ]);

            return $this->success($fav->load('route'), 'Route saved to favourites.', 201);
        }

        $request->validate(['target_id' => ['exists:stops,id']]);
        $fav = FavouriteStop::updateOrCreate(
            ['user_id' => $userId, 'stop_id' => $validated['target_id']],
            [
                'arrival_alert_enabled' => $validated['arrival_alert_enabled'] ?? true,
                'alert_minutes_before' => $validated['alert_minutes_before'] ?? 10,
            ]
        );

        return $this->success($fav->load('stop'), 'Stop saved to favourites.', 201);
    }

    public function destroy(Request $request, string $type, int $targetId): JsonResponse
    {
        $userId = $request->user()->id;

        $deleted = match ($type) {
            'bus' => FavouriteBus::where('user_id', $userId)->where('bus_id', $targetId)->delete(),
            'route' => FavouriteRoute::where('user_id', $userId)->where('route_id', $targetId)->delete(),
            'stop' => FavouriteStop::where('user_id', $userId)->where('stop_id', $targetId)->delete(),
            default => 0,
        };

        if (! $deleted) {
            return $this->error('Favourite item not found.', 404);
        }

        return $this->success(null, 'Removed from favourites.');
    }
}
