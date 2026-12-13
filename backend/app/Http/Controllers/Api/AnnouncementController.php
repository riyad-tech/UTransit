<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\User;
use App\Services\AuditService;
use App\Services\FcmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly FcmService $fcm) {}

    public function index(Request $request): JsonResponse
    {
        $query = Announcement::query()
            ->with(['author:id,name', 'route:id,code,name,color_hex'])
            ->where('is_published', true)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()));

        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        return $this->success($query->latest()->limit(50)->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'route_id' => ['nullable', 'integer', 'exists:routes,id'],
            'category' => ['required', 'string', Rule::in(['notice', 'schedule_change', 'emergency', 'holiday', 'disruption'])],
            'priority' => ['sometimes', 'string', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        $announcement = Announcement::create(array_merge($validated, [
            'author_id' => $request->user()->id,
            'priority' => $validated['priority'] ?? 'normal',
            'is_published' => $validated['is_published'] ?? true,
        ]));

        // Broadcast in-app notification to active users for published announcements
        if ($announcement->is_published) {
            User::where('status', 'active')->chunkById(100, function ($users) use ($announcement): void {
                foreach ($users as $u) {
                    $this->fcm->notifyUser(
                        $u,
                        $announcement->category === 'disruption' ? 'disruption' : 'announcement',
                        $announcement->title,
                        mb_substr($announcement->body, 0, 220),
                        ['announcement_id' => $announcement->id, 'route_id' => $announcement->route_id],
                        $announcement->priority === 'urgent'
                    );
                }
            });
        }

        AuditService::log('announcement.created', $request->user(), Announcement::class, $announcement->id, null, $announcement->toArray(), $request);

        return $this->success($announcement->load('author:id,name', 'route:id,code,name'), 'Announcement published.', 201);
    }

    public function destroy(Request $request, Announcement $announcement): JsonResponse
    {
        $old = $announcement->toArray();
        $announcement->delete();

        AuditService::log('announcement.deleted', $request->user(), Announcement::class, $announcement->id, $old, null, $request);

        return $this->success(null, 'Announcement deleted.');
    }
}
