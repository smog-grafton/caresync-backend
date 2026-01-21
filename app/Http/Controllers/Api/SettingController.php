<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class SettingController extends Controller
{
    /**
     * Get all settings or by group
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Only admins can view settings
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view settings',
                ], 403);
            }

            $group = $request->query('group');

            if ($group) {
                $settings = Setting::getByGroup($group);
            } else {
                $settings = Setting::allForApp();
            }

            return response()->json([
                'success' => true,
                'data' => $settings,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch settings: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch settings',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get public facility branding (logo, favicon, name) - accessible to all authenticated users
     */
    public function branding(Request $request): JsonResponse
    {
        try {
            // Get only branding-related settings (public info)
            $settings = [
                'facility_name' => Setting::get('facility_name', 'CareSync'),
                'facility_logo' => Setting::get('facility_logo', ''),
                'facility_favicon' => Setting::get('facility_favicon', ''),
            ];

            return response()->json([
                'success' => true,
                'data' => $settings,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch branding: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch branding',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update multiple settings
     */
    public function update(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Only admins can update settings
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to update settings',
                ], 403);
            }

            $validated = $request->validate([
                'settings' => 'required|array',
                'settings.*.key' => 'required|string',
                'settings.*.value' => 'nullable|string',
                'settings.*.group' => 'nullable|string',
                'settings.*.description' => 'nullable|string',
            ]);

            foreach ($validated['settings'] as $setting) {
                Setting::set(
                    $setting['key'],
                    $setting['value'] ?? null,
                    $setting['group'] ?? 'general',
                    $setting['description'] ?? null
                );
            }

            return response()->json([
                'success' => true,
                'message' => 'Settings updated successfully',
                'data' => Setting::allForApp(),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to update settings: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update settings',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get a single setting by key
     */
    public function show(string $key): JsonResponse
    {
        try {
            $value = Setting::get($key);

            return response()->json([
                'success' => true,
                'data' => [
                    'key' => $key,
                    'value' => $value,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch setting: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch setting',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Upload facility logo
     */
    public function uploadLogo(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 403);
            }

            $request->validate([
                'logo' => 'required|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            ]);

            $file = $request->file('logo');
            $filename = 'logo-' . time() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('facility', $filename, 'public');

            Setting::set('facility_logo', $path, 'facility', 'Facility logo file path');

            return response()->json([
                'success' => true,
                'message' => 'Logo uploaded successfully',
                'data' => [
                    'path' => $path,
                    'url' => asset('storage/' . $path),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to upload logo: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload logo',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Upload facility favicon
     */
    public function uploadFavicon(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 403);
            }

            $request->validate([
                'favicon' => 'required|image|mimes:ico,png|max:512',
            ]);

            $file = $request->file('favicon');
            $filename = 'favicon-' . time() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('facility', $filename, 'public');

            Setting::set('facility_favicon', $path, 'facility', 'Facility favicon file path');

            return response()->json([
                'success' => true,
                'message' => 'Favicon uploaded successfully',
                'data' => [
                    'path' => $path,
                    'url' => asset('storage/' . $path),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to upload favicon: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload favicon',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}

