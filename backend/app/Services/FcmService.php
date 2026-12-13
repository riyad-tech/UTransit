<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FcmService
{
    public function notifyUser(
        User $user,
        string $type,
        string $title,
        string $body,
        array $data = [],
        bool $sendPush = true,
    ): AppNotification {
        $notification = AppNotification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'channel' => ($sendPush && $user->fcm_token) ? 'both' : 'in_app',
            'sent_at' => now(),
        ]);

        if ($sendPush && $user->fcm_token && config('services.fcm.server_key')) {
            try {
                Http::withToken((string) config('services.fcm.server_key'))
                    ->timeout(5)
                    ->post((string) config('services.fcm.endpoint', 'https://fcm.googleapis.com/fcm/send'), [
                        'to' => $user->fcm_token,
                        'notification' => [
                            'title' => $title,
                            'body' => $body,
                        ],
                        'data' => array_merge($data, ['type' => $type]),
                    ]);
            } catch (\Throwable $e) {
                Log::warning('FCM push delivery failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        return $notification;
    }
}
