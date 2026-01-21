<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ResidentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            
            // Get business ID from user (for multi-tenant support)
            $businessId = $user->businesses()->first()?->id;
            
            $query = Resident::query();
            
            // Filter by business if not facility admin (admins see all)
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->forBusiness($businessId);
            }
            
            // For staff (caregivers, nurses, supervisors), filter by assigned residents
            // Facility admins see all residents in their business
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                // Staff can only see residents they're assigned to
                $query->whereHas('assignedUsers', function($q) use ($user) {
                    $q->where('users.id', $user->id)
                      ->where('resident_user.is_active', true);
                });
            }
            
            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('full_name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%");
                });
            }
            
            // Filter by status
            if ($request->has('status')) {
                if ($request->status === 'active') {
                    $query->active();
                } elseif ($request->status === 'inactive') {
                    $query->where('is_active', false);
                }
            }
            
            // Filter by mobility status
            if ($request->has('mobility_status')) {
                $query->where('mobility_status', $request->mobility_status);
            }
            
            // Filter by cognitive status
            if ($request->has('cognitive_status')) {
                $query->where('cognitive_status', $request->cognitive_status);
            }
            
            // Pagination
            $perPage = $request->get('per_page', 15);
            $residents = $query->with(['assignedUsers', 'business'])
                ->orderBy('created_at', 'desc')
                ->paginate($perPage);
            
            return response()->json([
                'success' => true,
                'data' => $residents,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch residents',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        try {
            $user = $request->user();
            
            // Check permissions
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. Only admins and supervisors can create residents.',
                ], 403);
            }
            
            $validator = Validator::make($request->all(), [
                'full_name' => 'required|string|max:255',
                'date_of_birth' => 'nullable|date',
                'age' => 'nullable|integer|min:0|max:150',
                'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
                'phone' => 'nullable|string|max:20',
                'email' => 'nullable|email|max:255',
                'address' => 'nullable|string',
                'city' => 'nullable|string|max:100',
                'state' => 'nullable|string|max:100',
                'zip_code' => 'nullable|string|max:20',
                'country' => 'nullable|string|max:100',
                'nhs_number' => 'nullable|string|max:255',
                'internal_id' => 'nullable|string|max:255',
                'medical_conditions' => 'nullable|array',
                'allergies' => 'nullable|string',
                'dietary_preferences' => 'nullable|string',
                'mobility_status' => 'nullable|in:independent,cane,walker,assisted,wheelchair,bedridden',
                'cognitive_status' => 'nullable|in:normal,mild_impairment,moderate_impairment,severe_impairment',
                'communication_needs' => 'nullable|string',
                'communication_preferences' => 'nullable|string',
                'emergency_contacts' => 'nullable|array',
                'advance_care_plans' => 'nullable|array',
                'risk_flags' => 'nullable|array',
                'notes' => 'nullable|string',
                'photo' => 'nullable|string',
                'is_active' => 'nullable|boolean',
                'admission_date' => 'nullable|date',
                'assigned_user_ids' => 'nullable|array',
                'assigned_user_ids.*' => 'exists:users,id',
            ]);
            
            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }
            
            $data = $validator->validated();
            
            // Get business ID from user
            $businessId = $user->businesses()->first()?->id;
            if ($businessId) {
                $data['business_id'] = $businessId;
            }
            
            // Calculate age if date_of_birth provided
            if (isset($data['date_of_birth']) && !isset($data['age'])) {
                $data['age'] = \Carbon\Carbon::parse($data['date_of_birth'])->age;
            }
            
            // Extract assigned user IDs
            $assignedUserIds = $data['assigned_user_ids'] ?? [];
            unset($data['assigned_user_ids']);
            
            // Create resident
            $resident = Resident::create($data);
            
            // Assign users if provided
            if (!empty($assignedUserIds)) {
                $syncData = [];
                foreach ($assignedUserIds as $userId) {
                    $syncData[$userId] = [
                        'is_primary' => false,
                        'assigned_at' => now(),
                        'is_active' => true,
                    ];
                }
                $resident->users()->sync($syncData);
            }
            
            // Load relationships
            $resident->load(['assignedUsers', 'business']);
            
            return response()->json([
                'success' => true,
                'message' => 'Resident created successfully',
                'data' => $resident,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create resident',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        try {
            $resident = Resident::with([
                'assignedUsers',
                'users', // Include all users (active and inactive)
                'business',
                'prescriptions.medication',
                'visits.assignedStaff',
                'tasks.assignedUser',
            ])->findOrFail($id);
            
            // Check access permissions
            $user = $request->user();
            $businessId = $user->businesses()->first()?->id;
            
            // Staff can only see residents they're assigned to
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                $isAssigned = $resident->assignedUsers()->where('users.id', $user->id)->exists();
                if (!$isAssigned) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized access',
                    ], 403);
                }
            } elseif (!$user->isFacilityAdmin() && $resident->business_id !== $businessId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access',
                ], 403);
            }
            
            // Ensure assigned_users is accessible in camelCase for frontend
            $residentData = $resident->toArray();
            if ($resident->relationLoaded('assignedUsers')) {
                $residentData['assigned_users'] = $resident->assignedUsers->map(function($user) {
                    return array_merge($user->toArray(), [
                        'pivot' => $user->pivot ? [
                            'is_primary' => $user->pivot->is_primary,
                            'assigned_at' => $user->pivot->assigned_at,
                            'is_active' => $user->pivot->is_active,
                        ] : null
                    ]);
                })->toArray();
            }
            
            return response()->json([
                'success' => true,
                'data' => $residentData,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Resident not found',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch resident',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        try {
            $resident = Resident::findOrFail($id);
            $user = $request->user();
            
            // Check permissions
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. Only admins and supervisors can update residents.',
                ], 403);
            }
            
            $validator = Validator::make($request->all(), [
                'full_name' => 'sometimes|required|string|max:255',
                'date_of_birth' => 'nullable|date',
                'age' => 'nullable|integer|min:0|max:150',
                'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
                'phone' => 'nullable|string|max:20',
                'email' => 'nullable|email|max:255',
                'address' => 'nullable|string',
                'city' => 'nullable|string|max:100',
                'state' => 'nullable|string|max:100',
                'zip_code' => 'nullable|string|max:20',
                'country' => 'nullable|string|max:100',
                'nhs_number' => 'nullable|string|max:255',
                'internal_id' => 'nullable|string|max:255',
                'medical_conditions' => 'nullable|array',
                'allergies' => 'nullable|string',
                'dietary_preferences' => 'nullable|string',
                'mobility_status' => 'nullable|in:independent,cane,walker,assisted,wheelchair,bedridden',
                'cognitive_status' => 'nullable|in:normal,mild_impairment,moderate_impairment,severe_impairment',
                'communication_needs' => 'nullable|string',
                'communication_preferences' => 'nullable|string',
                'emergency_contacts' => 'nullable|array',
                'advance_care_plans' => 'nullable|array',
                'risk_flags' => 'nullable|array',
                'notes' => 'nullable|string',
                'photo' => 'nullable|string',
                'is_active' => 'nullable|boolean',
                'admission_date' => 'nullable|date',
                'discharge_date' => 'nullable|date',
                'assigned_user_ids' => 'nullable|array',
                'assigned_user_ids.*' => 'exists:users,id',
            ]);
            
            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }
            
            $data = $validator->validated();
            
            // Calculate age if date_of_birth provided
            if (isset($data['date_of_birth']) && !isset($data['age'])) {
                $data['age'] = \Carbon\Carbon::parse($data['date_of_birth'])->age;
            }
            
            // Extract assigned user IDs
            $assignedUserIds = $data['assigned_user_ids'] ?? null;
            if (isset($data['assigned_user_ids'])) {
                unset($data['assigned_user_ids']);
            }
            
            // Update resident
            $resident->update($data);
            
            // Update assigned users if provided
            if ($assignedUserIds !== null) {
                $syncData = [];
                foreach ($assignedUserIds as $userId) {
                    $syncData[$userId] = [
                        'is_primary' => false,
                        'assigned_at' => now(),
                        'is_active' => true,
                    ];
                }
                $resident->users()->sync($syncData);
            }
            
            // Load relationships
            $resident->load(['assignedUsers', 'business']);
            
            return response()->json([
                'success' => true,
                'message' => 'Resident updated successfully',
                'data' => $resident,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Resident not found',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update resident',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        try {
            $resident = Resident::findOrFail($id);
            $user = $request->user();
            
            // Check permissions - only facility admin can delete
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. Only facility admins can delete residents.',
                ], 403);
            }
            
            $resident->delete();
            
            return response()->json([
                'success' => true,
                'message' => 'Resident deleted successfully',
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Resident not found',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete resident',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Assign staff to a resident.
     */
    public function assignStaff(Request $request, string $id)
    {
        try {
            $resident = Resident::findOrFail($id);
            $user = $request->user();
            
            // Check permissions - only admin and supervisor can assign staff
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to assign staff',
                ], 403);
            }
            
            $validator = Validator::make($request->all(), [
                'user_ids' => 'required|array',
                'user_ids.*' => 'exists:users,id',
                'is_primary' => 'nullable|array',
            ]);
            
            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }
            
            $userIds = $request->user_ids;
            $isPrimary = $request->is_primary ?? [];
            
            // Sync assignments
            $syncData = [];
            foreach ($userIds as $userId) {
                $syncData[$userId] = [
                    'is_primary' => in_array($userId, $isPrimary),
                    'assigned_at' => now(),
                    'is_active' => true,
                ];
            }
            
            $resident->users()->sync($syncData);
            
            // Reload relationships
            $resident->load(['assignedUsers', 'users']);
            
            return response()->json([
                'success' => true,
                'message' => 'Staff assigned successfully',
                'data' => $resident,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to assign staff',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
