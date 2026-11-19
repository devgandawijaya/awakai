<?php

namespace App\Modules\Notification\Controllers;

use App\Core\Responses\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Notification\Models\Notification;
use App\Modules\Notification\Models\NotificationPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Get paginated notifications for current user with unread counter.
     * GET /api/v1/notifications
     */
    public function index(Request $request): JsonResponse
    {
        $user = auth()->user();
        $companyId = app('current_company_id');

        $notifications = Notification::where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        $unreadCount = Notification::where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->whereNull('read_at')
            ->count();

        return ApiResponse::success([
            'unread_count' => $unreadCount,
            'notifications' => $notifications,
        ], 'Notifikasi berhasil diambil.');
    }

    /**
     * Mark a specific notification as read.
     * POST /api/v1/notifications/{id}/read
     */
    public function markAsRead(string $id): JsonResponse
    {
        $user = auth()->user();
        $notification = Notification::where('user_id', $user->id)->findOrFail($id);

        $notification->update(['read_at' => now()]);

        return ApiResponse::success($notification, 'Notifikasi ditandai sebagai telah dibaca.');
    }

    /**
     * Mark all notifications as read.
     * POST /api/v1/notifications/read-all
     */
    public function markAllAsRead(): JsonResponse
    {
        $user = auth()->user();
        $companyId = app('current_company_id');

        Notification::where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return ApiResponse::success(null, 'Seluruh notifikasi ditandai telah dibaca.');
    }

    /**
     * Get user notification preferences.
     * GET /api/v1/notifications/preferences
     */
    public function getPreferences(): JsonResponse
    {
        $user = auth()->user();
        $preferences = NotificationPreference::where('user_id', $user->id)->get();

        return ApiResponse::success($preferences, 'Preferensi notifikasi berhasil diambil.');
    }

    /**
     * Update user notification preferences.
     * PUT /api/v1/notifications/preferences
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $request->validate([
            'preferences' => 'required|array',
            'preferences.*.event_key' => 'required|string',
            'preferences.*.in_app_enabled' => 'required|boolean',
            'preferences.*.email_enabled' => 'required|boolean',
            'preferences.*.telegram_enabled' => 'required|boolean',
        ]);

        $user = auth()->user();

        foreach ($request->input('preferences') as $pref) {
            NotificationPreference::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'event_key' => $pref['event_key'],
                ],
                [
                    'in_app_enabled' => $pref['in_app_enabled'],
                    'email_enabled' => $pref['email_enabled'],
                    'telegram_enabled' => $pref['telegram_enabled'],
                ]
            );
        }

        $updated = NotificationPreference::where('user_id', $user->id)->get();
        return ApiResponse::success($updated, 'Preferensi notifikasi berhasil diperbarui.');
    }
}
