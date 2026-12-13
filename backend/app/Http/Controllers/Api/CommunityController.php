<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\LostFoundItem;
use App\Models\PassengerReport;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommunityController extends Controller
{
    use ApiResponse;

    public function reports(Request $request): JsonResponse
    {
        $query = PassengerReport::query()
            ->with(['user:id,name', 'bus:id,bus_number', 'route:id,code,name']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return $this->success($query->latest()->limit(60)->get());
    }

    public function storeReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bus_id' => ['nullable', 'integer', 'exists:buses,id'],
            'route_id' => ['nullable', 'integer', 'exists:routes,id'],
            'trip_id' => ['nullable', 'integer', 'exists:trips,id'],
            'category' => ['required', 'string', Rule::in(['delay', 'crowding', 'breakdown', 'safety', 'route_deviation', 'driver_conduct', 'other'])],
            'severity' => ['sometimes', 'string', Rule::in(['low', 'medium', 'high', 'critical'])],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:2000'],
        ]);

        $report = PassengerReport::create(array_merge($validated, [
            'user_id' => $request->user()->id,
            'severity' => $validated['severity'] ?? 'medium',
            'status' => 'open',
        ]));

        return $this->success($report->load('bus:id,bus_number', 'route:id,code,name'), 'Report submitted.', 201);
    }

    public function reviewReport(Request $request, PassengerReport $report): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['open', 'reviewing', 'resolved', 'dismissed'])],
            'resolution_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $report->update([
            'status' => $validated['status'],
            'resolution_notes' => $validated['resolution_notes'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        AuditService::log('report.reviewed', $request->user(), PassengerReport::class, $report->id, null, $validated, $request);

        return $this->success($report->fresh(), 'Report status updated.');
    }

    public function lostFound(Request $request): JsonResponse
    {
        $query = LostFoundItem::query()
            ->with(['user:id,name', 'bus:id,bus_number', 'route:id,code,name']);

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return $this->success($query->latest()->limit(60)->get());
    }

    public function storeLostFound(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['lost', 'found'])],
            'bus_id' => ['nullable', 'integer', 'exists:buses,id'],
            'route_id' => ['nullable', 'integer', 'exists:routes,id'],
            'item_name' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:2000'],
            'contact_info' => ['nullable', 'string', 'max:160'],
            'occurred_at' => ['nullable', 'date'],
        ]);

        $item = LostFoundItem::create(array_merge($validated, [
            'user_id' => $request->user()->id,
            'status' => 'open',
        ]));

        return $this->success($item->load('bus:id,bus_number', 'route:id,code,name'), 'Lost & Found listing posted.', 201);
    }

    public function updateLostFound(Request $request, LostFoundItem $item): JsonResponse
    {
        if ($item->user_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            return $this->error('Only the author or an administrator can update this listing.', 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['open', 'claimed', 'resolved', 'closed'])],
        ]);

        $item->update([
            'status' => $validated['status'],
            'resolved_by' => in_array($validated['status'], ['resolved', 'closed'], true) ? $request->user()->id : null,
            'resolved_at' => in_array($validated['status'], ['resolved', 'closed'], true) ? now() : null,
        ]);

        return $this->success($item->fresh(), 'Lost & Found status updated.');
    }
}
