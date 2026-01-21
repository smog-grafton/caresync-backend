<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /**
     * Get users for assignment (caregivers, nurses, etc.)
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            
            // Get business ID from user
            $businessId = $user->businesses()->first()?->id;
            
            $query = User::query();
            
            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->whereHas('businesses', function($q) use ($businessId) {
                    $q->where('business_id', $businessId)->where('business_user.is_active', true);
                });
            }
            
            // Filter by roles (caregivers, nurses, supervisors)
            if ($request->has('roles')) {
                $roles = is_array($request->roles) ? $request->roles : explode(',', $request->roles);
                $query->whereHas('roles', function($q) use ($roles) {
                    $q->whereIn('slug', $roles);
                });
            } else {
                // Default: get caregivers and nurses
                $query->whereHas('roles', function($q) {
                    $q->whereIn('slug', ['caregiver', 'nurse', 'supervisor']);
                });
            }
            
            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%");
                });
            }
            
            $users = $query->with('roles')
                ->select('id', 'name', 'email')
                ->orderBy('name')
                ->get()
                ->map(function($user) {
                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => $user->primaryRole?->slug,
                        'role_name' => $user->primaryRole?->name,
                    ];
                });
            
            return response()->json([
                'success' => true,
                'data' => $users,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch users',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
