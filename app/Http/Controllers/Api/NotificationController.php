<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PaginatesResponses;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\User;
use App\Services\FcmService;
use Illuminate\Http\Request;
use Carbon\Carbon;

class NotificationController extends Controller
{
    use PaginatesResponses;

    /**
     * Get in-app notifications for authenticated user
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // Own notifications plus this shop's broadcasts; email templates and other users' rows never show.
        $query = Notification::inboxOf($user, parentId())->orderBy('id', 'desc');

        // Unread count covers every notification, not just the requested page.
        $unreadCount = (clone $query)->where(function ($q) {
            $q->whereNull('is_read')->orWhere('is_read', false);
        })->count();

        [$rows, $meta] = $this->fetchList($query);

        $notifications = $rows->map(function ($n) {
            $createdAt = $n->created_at ? Carbon::parse($n->created_at) : null;
            $dateGroup = 'older';
            $timeFormatted = '';

            if ($createdAt) {
                $now = Carbon::now();
                if ($createdAt->isToday()) {
                    $dateGroup = 'today';
                    $timeFormatted = $createdAt->format('h:i A');
                } elseif ($createdAt->isYesterday()) {
                    $dateGroup = 'yesterday';
                    $timeFormatted = 'Yesterday';
                } elseif ($createdAt->greaterThanOrEqualTo($now->copy()->subDays(7))) {
                    $dateGroup = 'earlier_this_week';
                    $timeFormatted = $createdAt->format('D');
                } else {
                    $dateGroup = 'older';
                    $timeFormatted = $createdAt->format('M d');
                }
            }

            return [
                'id' => (int) $n->id,
                'type' => $n->type ?? 'general',
                'module' => $n->module ?? 'system',
                'title' => $n->subject ?? 'Notification',
                'subject' => $n->subject ?? 'Notification',
                'message' => $n->message ?? '',
                'is_read' => (bool) ($n->is_read ?? false),
                'created_at' => $createdAt ? $createdAt->format('Y-m-d H:i') : '',
                'time_formatted' => $timeFormatted,
                'date_group' => $dateGroup,
            ];
        });

        return $this->listResponse($notifications, $meta, 'notifications', ['unread_count' => $unreadCount]);
    }

    /**
     * A notification the current user can mutate:
     *  - any notification addressed directly to them, or
     *  - for shop owners / super admins, an in-app broadcast belonging to their own shop
     *    (never email/SMS templates or other shops' rows).
     */
    private function ownNotification(Request $request, $id): ?Notification
    {
        $user = $request->user();
        $query = Notification::where('id', $id);

        if (in_array($user->type, ['owner', 'super admin'], true)) {
            return $query->inboxOf($user, parentId())->first();
        }

        return $query->where('user_id', $user->id)->first();
    }

    /**
     * Mark all notifications as read
     */
    public function markAllAsRead(Request $request)
    {
        $user = $request->user();

        if (in_array($user->type, ['owner', 'super admin'], true)) {
            Notification::inboxOf($user, parentId())->update(['is_read' => true]);
        } else {
            Notification::where('user_id', $user->id)->update(['is_read' => true]);
        }

        return response()->json(['success' => true, 'message' => 'All notifications marked as read']);
    }

    /**
     * Mark single notification as read
     */
    public function markAsRead(Request $request, $id)
    {
        $notification = $this->ownNotification($request, $id);
        if (!$notification) {
            return response()->json(['success' => false, 'message' => 'Notification not found'], 404);
        }

        $notification->is_read = true;
        $notification->save();

        return response()->json(['success' => true, 'message' => 'Notification marked as read']);
    }

    /**
     * Delete single notification
     */
    public function destroy(Request $request, $id)
    {
        $notification = $this->ownNotification($request, $id);
        if (!$notification) {
            return response()->json(['success' => false, 'message' => 'Notification not found'], 404);
        }

        $notification->delete();

        return response()->json(['success' => true, 'message' => 'Notification deleted successfully']);
    }

    /**
     * Clear all notifications for user
     */
    public function clearAll(Request $request)
    {
        $user = $request->user();

        if (in_array($user->type, ['owner', 'super admin'], true)) {
            Notification::inboxOf($user, parentId())->delete();
        } else {
            Notification::where('user_id', $user->id)->delete();
        }

        return response()->json(['success' => true, 'message' => 'All notifications cleared']);
    }

    /**
     * Helper method to send in-app notification & optional FCM Push
     */
    public static function createNotification($userId, $type, $subject, $message, $parentId = 0)
    {
        $notification = Notification::create([
            'user_id' => $userId,
            'type' => $type,
            'subject' => $subject,
            'message' => $message,
            'module' => $type,
            'is_read' => false,
            'parent_id' => $parentId,
        ]);

        // Trigger FCM Push if target user has registered FCM token
        try {
            if ($userId && $userId > 0) {
                $targetUser = User::find($userId);
                if ($targetUser && !empty($targetUser->fcm_token)) {
                    FcmService::sendNotification(
                        $targetUser->fcm_token,
                        $subject,
                        $message,
                        [
                            'type' => $type,
                            'notification_id' => (string) $notification->id,
                        ]
                    );
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('Failed to dispatch FCM push: ' . $e->getMessage());
        }

        return $notification;
    }
}
