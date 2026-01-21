<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotificationPreference;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class NotificationPreferenceController extends Controller
{
    /**
     * Get notification preferences for the authenticated user.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            
            $preferences = NotificationPreference::where('user_id', $user->id)->get();
            
            return response()->json([
                'success' => true,
                'data' => $preferences,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch notification preferences: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch notification preferences',
            ], 500);
        }
    }

    /**
     * Update notification preferences.
     */
    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'preferences' => 'required|array',
            'preferences.*.notification_type' => 'required|string',
            'preferences.*.email_enabled' => 'sometimes|boolean',
            'preferences.*.push_enabled' => 'sometimes|boolean',
            'preferences.*.in_app_enabled' => 'sometimes|boolean',
            'preferences.*.channels' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $user = $request->user();
            
            foreach ($request->preferences as $pref) {
                NotificationPreference::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'notification_type' => $pref['notification_type'],
                    ],
                    [
                        'email_enabled' => $pref['email_enabled'] ?? true,
                        'push_enabled' => $pref['push_enabled'] ?? true,
                        'in_app_enabled' => $pref['in_app_enabled'] ?? true,
                        'channels' => $pref['channels'] ?? null,
                    ]
                );
            }

            return response()->json([
                'success' => true,
                'message' => 'Notification preferences updated successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to update notification preferences: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update notification preferences',
            ], 500);
        }
    }
}
