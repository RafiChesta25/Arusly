<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $notifications = $request->user()
            ->notifications()
            ->latest()
            ->paginate($filters['per_page'] ?? 20);

        $notifications->through(
            fn (DatabaseNotification $notification) => $this->notificationData($notification)
        );

        return response()->json([
            ...$notifications->toArray(),
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $record = $request->user()
            ->notifications()
            ->whereKey($notification)
            ->firstOrFail();

        if ($record->read_at === null) {
            $record->markAsRead();
        }

        return response()->json([
            'data' => $this->notificationData($record->fresh()),
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function readAll(Request $request): JsonResponse
    {
        $marked = $request->user()
            ->unreadNotifications()
            ->update(['read_at' => now()]);

        return response()->json([
            'marked' => $marked,
            'unread_count' => 0,
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * @return array<string, mixed>
     */
    private function notificationData(DatabaseNotification $notification): array
    {
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'title' => $data['title'] ?? 'Notifikasi',
            'message' => $data['message'] ?? '',
            'type' => $data['type'] ?? 'general',
            'route' => $data['route'] ?? null,
            'reference_type' => $data['reference_type'] ?? null,
            'reference_id' => $data['reference_id'] ?? null,
            'created_at' => $notification->created_at?->toISOString(),
            'read_at' => $notification->read_at?->toISOString(),
            'is_read' => $notification->read_at !== null,
        ];
    }
}
