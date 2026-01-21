<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationController extends Controller
{
    /**
     * Get notifications for the authenticated user.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            
            $query = UserNotification::with(['notification.creator'])
                ->where('user_id', $user->id)
                ->orderBy('created_at', 'desc');

            // Filter by read status
            if ($request->has('read')) {
                $isRead = filter_var($request->read, FILTER_VALIDATE_BOOLEAN);
                if ($isRead) {
                    $query->whereNotNull('read_at');
                } else {
                    $query->whereNull('read_at');
                }
            }

            // Filter by type
            if ($request->has('type')) {
                $query->whereHas('notification', function ($q) use ($request) {
                    $q->where('type', $request->type);
                });
            }

            // Filter by priority
            if ($request->has('priority')) {
                $query->whereHas('notification', function ($q) use ($request) {
                    $q->where('priority', $request->priority);
                });
            }

            // Pagination
            $perPage = $request->get('per_page', 20);
            $notifications = $query->paginate($perPage);

            // Format response
            $formattedNotifications = $notifications->map(function ($userNotification) {
                $notification = $userNotification->notification;
                return [
                    'id' => $userNotification->id,
                    'notification_id' => $notification->id,
                    'title' => $notification->title,
                    'subtitle' => $notification->message,
                    'time' => $this->formatTimeAgo($userNotification->created_at),
                    'read' => $userNotification->read_at !== null,
                    'read_at' => $userNotification->read_at?->toISOString(),
                    'type' => $notification->type,
                    'icon' => $notification->icon,
                    'color' => $notification->color,
                    'priority' => $notification->priority,
                    'data' => $notification->data,
                    'created_at' => $userNotification->created_at->toISOString(),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedNotifications,
                'meta' => [
                    'current_page' => $notifications->currentPage(),
                    'last_page' => $notifications->lastPage(),
                    'per_page' => $notifications->perPage(),
                    'total' => $notifications->total(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch notifications: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch notifications',
            ], 500);
        }
    }

    /**
     * Get unread notification count.
     */
    public function count(Request $request)
    {
        try {
            $user = $request->user();
            
            $unreadCount = UserNotification::where('user_id', $user->id)
                ->whereNull('read_at')
                ->count();

            return response()->json([
                'success' => true,
                'data' => [
                    'unread_count' => $unreadCount,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to get notification count: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to get notification count',
            ], 500);
        }
    }

    /**
     * Mark notification as read.
     */
    public function markAsRead(Request $request, $id)
    {
        try {
            $user = $request->user();
            
            $userNotification = UserNotification::where('id', $id)
                ->where('user_id', $user->id)
                ->first();

            if (!$userNotification) {
                return response()->json([
                    'success' => false,
                    'message' => 'Notification not found',
                ], 404);
            }

            if (!$userNotification->read_at) {
                $userNotification->markAsRead();
            }

            return response()->json([
                'success' => true,
                'message' => 'Notification marked as read',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to mark notification as read: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to mark notification as read',
            ], 500);
        }
    }

    /**
     * Mark all notifications as read.
     */
    public function markAllAsRead(Request $request)
    {
        try {
            $user = $request->user();
            
            $updated = UserNotification::where('user_id', $user->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            return response()->json([
                'success' => true,
                'message' => 'All notifications marked as read',
                'data' => [
                    'updated_count' => $updated,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to mark all notifications as read: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to mark all notifications as read',
            ], 500);
        }
    }

    /**
     * Delete a notification.
     */
    public function destroy(Request $request, $id)
    {
        try {
            $user = $request->user();
            
            $userNotification = UserNotification::where('id', $id)
                ->where('user_id', $user->id)
                ->first();

            if (!$userNotification) {
                return response()->json([
                    'success' => false,
                    'message' => 'Notification not found',
                ], 404);
            }

            $userNotification->delete();

            return response()->json([
                'success' => true,
                'message' => 'Notification deleted',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete notification: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete notification',
            ], 500);
        }
    }

    /**
     * Format time ago string.
     */
    private function formatTimeAgo($timestamp): string
    {
        if (!$timestamp) {
            return '';
        }

        $diff = now()->diffInSeconds($timestamp);

        if ($diff < 60) {
            return 'Just now';
        } elseif ($diff < 3600) {
            $minutes = floor($diff / 60);
            return "{$minutes}m ago";
        } elseif ($diff < 86400) {
            $hours = floor($diff / 3600);
            return "{$hours}h ago";
        } elseif ($diff < 604800) {
            $days = floor($diff / 86400);
            return "{$days}d ago";
        } else {
            return $timestamp->format('M d, Y h:i A');
        }
    }
}
