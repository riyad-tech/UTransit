<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChatMessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $message;

    public function __construct(Message $message)
    {
        $message->loadMissing(['user:id,name,last_active_at', 'reactions']);

        $this->message = [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'body' => $message->body,
            'is_pinned' => $message->is_pinned,
            'created_at' => $message->created_at?->toIso8601String(),
            'user' => [
                'id' => $message->user?->id,
                'name' => $message->user?->name,
                'last_active_at' => $message->user?->last_active_at?->toIso8601String(),
                'is_online' => $message->user?->last_active_at?->gt(now()->subMinutes(5)) ?? false,
            ],
            'reactions' => $message->reactions->groupBy('emoji')->map->count()->all(),
        ];
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('utransit.conversation.'.$this->message['conversation_id'])];
    }

    public function broadcastAs(): string
    {
        return 'chat.message.sent';
    }
}
