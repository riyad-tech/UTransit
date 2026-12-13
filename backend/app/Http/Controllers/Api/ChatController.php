<?php

namespace App\Http\Controllers\Api;

use App\Events\ChatMessageSent;
use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    use ApiResponse;

    public function conversations(Request $request): JsonResponse
    {
        $query = Conversation::query()->with(['bus:id,bus_number,name', 'route:id,code,name,color_hex']);

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }

        return $this->success($query->orderByDesc('last_message_at')->orderBy('title')->get());
    }

    public function messages(Conversation $conversation): JsonResponse
    {
        $messages = $conversation->messages()
            ->with(['user:id,name,last_active_at', 'reactions'])
            ->limit(60)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (Message $m) => [
                'id' => $m->id,
                'conversation_id' => $m->conversation_id,
                'body' => $m->body,
                'is_pinned' => $m->is_pinned,
                'created_at' => $m->created_at?->toIso8601String(),
                'user' => [
                    'id' => $m->user?->id,
                    'name' => $m->user?->name,
                    'last_active_at' => $m->user?->last_active_at?->toIso8601String(),
                    'is_online' => $m->user?->last_active_at?->gt(now()->subMinutes(5)) ?? false,
                ],
                'reactions' => $m->reactions->groupBy('emoji')->map->count()->all(),
            ]);

        return $this->success([
            'conversation' => $conversation,
            'messages' => $messages,
        ]);
    }

    public function sendMessage(Request $request, Conversation $conversation): JsonResponse
    {
        if ($conversation->is_locked && ! $request->user()->isAdmin()) {
            return $this->error('This chat room is currently locked by moderators.', 403);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:1000'],
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'user_id' => $request->user()->id,
            'body' => trim($validated['body']),
        ]);

        $conversation->forceFill(['last_message_at' => now()])->save();

        try {
            event(new ChatMessageSent($message));
        } catch (\Throwable) {
            // ignore broadcast outage
        }

        $message->load('user:id,name,last_active_at', 'reactions');

        return $this->success([
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'body' => $message->body,
            'created_at' => $message->created_at?->toIso8601String(),
            'user' => [
                'id' => $message->user->id,
                'name' => $message->user->name,
                'is_online' => true,
            ],
            'reactions' => [],
        ], 'Message sent.', 201);
    }

    public function react(Request $request, Message $message): JsonResponse
    {
        $validated = $request->validate([
            'emoji' => ['required', 'string', 'max:16'],
        ]);

        $existing = MessageReaction::where('message_id', $message->id)
            ->where('user_id', $request->user()->id)
            ->where('emoji', $validated['emoji'])
            ->first();

        if ($existing) {
            $existing->delete();
        } else {
            MessageReaction::create([
                'message_id' => $message->id,
                'user_id' => $request->user()->id,
                'emoji' => $validated['emoji'],
            ]);
        }

        $counts = MessageReaction::where('message_id', $message->id)
            ->get()
            ->groupBy('emoji')
            ->map->count()
            ->all();

        return $this->success(['reactions' => $counts], 'Reaction updated.');
    }

    public function deleteMessage(Request $request, Message $message): JsonResponse
    {
        $message->delete();
        AuditService::log('chat.message.deleted', $request->user(), Message::class, $message->id, null, null, $request);

        return $this->success(null, 'Message removed by moderator.');
    }

    public function toggleLock(Request $request, Conversation $conversation): JsonResponse
    {
        $conversation->update(['is_locked' => ! $conversation->is_locked]);
        AuditService::log('chat.room.lock_toggled', $request->user(), Conversation::class, $conversation->id, null, [
            'is_locked' => $conversation->is_locked,
        ], $request);

        return $this->success($conversation, $conversation->is_locked ? 'Room locked.' : 'Room unlocked.');
    }
}
