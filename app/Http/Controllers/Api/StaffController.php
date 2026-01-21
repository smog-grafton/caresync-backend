<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\StaffProfile;
use App\Models\StaffSkill;
use App\Models\StaffCertification;
use App\Models\StaffAvailability;
use App\Models\StaffSchedule;
use App\Models\Resident;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class StaffController extends Controller
{
    /**
     * Display a listing of staff members.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            $businessId = $user->businesses()->first()?->id;

            $query = User::query();

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->whereHas('businesses', function($q) use ($businessId) {
                    $q->where('business_id', $businessId)->where('business_user.is_active', true);
                });
            }

            // Filter by roles (exclude facility_admin from staff list)
            $query->whereHas('roles', function($q) {
                $q->whereIn('slug', ['caregiver', 'nurse', 'supervisor', 'doctor']);
            });

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%");
                });
            }

            // Filter by role
            if ($request->has('role')) {
                $query->whereHas('roles', function($q) use ($request) {
                    $q->where('slug', $request->role);
                });
            }

            // Filter by employment status
            if ($request->has('employment_status')) {
                $query->whereHas('staffProfile', function($q) use ($request) {
                    $q->where('employment_status', $request->employment_status);
                });
            }

            $perPage = $request->get('per_page', 15);
            $staff = $query->with(['roles', 'staffProfile', 'assignedResidents'])
                ->orderBy('name')
                ->paginate($perPage);

            // Transform data
            $staff->getCollection()->transform(function($user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->primaryRole?->slug,
                    'role_name' => $user->primaryRole?->name,
                    'phone' => $user->staffProfile?->phone,
                    'employee_id' => $user->staffProfile?->employee_id,
                    'employment_status' => $user->staffProfile?->employment_status ?? 'active',
                    'avatar' => $user->staffProfile?->avatar,
                    'assigned_residents_count' => $user->assignedResidents->count(),
                    'hire_date' => $user->staffProfile?->hire_date,
                    'created_at' => $user->created_at,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $staff,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch staff',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created staff member.
     */
    public function store(Request $request)
    {
        try {
            $currentUser = $request->user();

            // Only admin and supervisor can create staff
            if (!$currentUser->isFacilityAdmin() && !$currentUser->hasRole('supervisor')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to create staff',
                ], 403);
            }

            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'email' => 'required|email|unique:users,email',
                'password' => 'required|string|min:8',
                'role' => 'required|string|in:facility_admin,caregiver,nurse,supervisor,doctor',
                'phone' => 'nullable|string|max:20',
                'address' => 'nullable|string',
                'city' => 'nullable|string|max:100',
                'state' => 'nullable|string|max:100',
                'zip_code' => 'nullable|string|max:20',
                'country' => 'nullable|string|max:100',
                'date_of_birth' => 'nullable|date',
                'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
                'employee_id' => 'nullable|string|max:255|unique:staff_profiles,employee_id',
                'hire_date' => 'nullable|date',
                'employment_status' => 'nullable|in:active,inactive,on_leave,terminated',
                'bio' => 'nullable|string',
                'avatar' => 'nullable|string',
                'emergency_contacts' => 'nullable|array',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            // Create user
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
            ]);

            // Assign role
            $role = \App\Models\Role::where('slug', $request->role)->first();
            if ($role) {
                $user->roles()->attach($role->id);
            }

            // Assign to business
            $businessId = $currentUser->businesses()->first()?->id;
            if ($businessId) {
                $user->businesses()->attach($businessId, [
                    'is_active' => true,
                    'joined_at' => now(),
                ]);
            }

            // Create staff profile
            $profileData = $request->only([
                'phone', 'address', 'city', 'state', 'zip_code', 'country',
                'date_of_birth', 'gender', 'employee_id', 'hire_date',
                'employment_status', 'bio', 'avatar', 'emergency_contacts'
            ]);
            $profileData['user_id'] = $user->id;
            $profileData['employment_status'] = $profileData['employment_status'] ?? 'active';
            $profileData['country'] = $profileData['country'] ?? 'US';

            StaffProfile::create($profileData);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Staff member created successfully',
                'data' => $user->load(['roles', 'staffProfile']),
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create staff member',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified staff member.
     */
    public function show(Request $request, string $id)
    {
        try {
            $currentUser = $request->user();

            $staff = User::with([
                'roles',
                'staffProfile',
                'skills',
                'certifications',
                'availabilities',
                'schedules' => function($q) {
                    $q->orderBy('schedule_date', 'desc')->limit(30);
                },
                'assignedResidents'
            ])->findOrFail($id);

            // Check authorization
            if (!$currentUser->isFacilityAdmin() && !$currentUser->hasRole('supervisor')) {
                // Staff can only view their own profile
                if ($currentUser->id != $id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to view this staff member',
                    ], 403);
                }
            }

            // Check business access
            $businessId = $currentUser->businesses()->first()?->id;
            if (!$currentUser->isFacilityAdmin() && $businessId) {
                $staffBusinessId = $staff->businesses()->first()?->id;
                if ($staffBusinessId != $businessId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to view this staff member',
                    ], 403);
                }
            }

            return response()->json([
                'success' => true,
                'data' => $staff,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch staff member',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified staff member.
     */
    public function update(Request $request, string $id)
    {
        try {
            $currentUser = $request->user();
            $staff = User::findOrFail($id);

            // Check authorization
            if (!$currentUser->isFacilityAdmin() && !$currentUser->hasRole('supervisor')) {
                // Staff can only edit their own profile (limited fields)
                if ($currentUser->id != $id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to update this staff member',
                    ], 403);
                }
            }

            $validator = Validator::make($request->all(), [
                'name' => 'sometimes|required|string|max:255',
                'email' => 'sometimes|required|email|unique:users,email,' . $id,
                'password' => 'sometimes|string|min:8',
                'role' => 'sometimes|string|in:caregiver,nurse,supervisor,doctor',
                'phone' => 'nullable|string|max:20',
                'address' => 'nullable|string',
                'city' => 'nullable|string|max:100',
                'state' => 'nullable|string|max:100',
                'zip_code' => 'nullable|string|max:20',
                'country' => 'nullable|string|max:100',
                'date_of_birth' => 'nullable|date',
                'gender' => 'nullable|in:male,female,other,prefer_not_to_say',
                'employee_id' => 'nullable|string|max:255|unique:staff_profiles,employee_id,' . $staff->staffProfile?->id,
                'hire_date' => 'nullable|date',
                'employment_status' => 'nullable|in:active,inactive,on_leave,terminated',
                'bio' => 'nullable|string',
                'avatar' => 'nullable|string',
                'emergency_contacts' => 'nullable|array',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            // Update user
            if ($request->has('name')) {
                $staff->name = $request->name;
            }
            if ($request->has('email')) {
                $staff->email = $request->email;
            }
            if ($request->has('password')) {
                $staff->password = Hash::make($request->password);
            }
            $staff->save();

            // Update role (only admin/supervisor)
            if ($request->has('role') && ($currentUser->isFacilityAdmin() || $currentUser->hasRole('supervisor'))) {
                $role = \App\Models\Role::where('slug', $request->role)->first();
                if ($role) {
                    $staff->roles()->sync([$role->id]);
                }
            }

            // Update or create staff profile
            $profileData = $request->only([
                'phone', 'address', 'city', 'state', 'zip_code', 'country',
                'date_of_birth', 'gender', 'employee_id', 'hire_date',
                'employment_status', 'bio', 'avatar', 'emergency_contacts'
            ]);

            if ($staff->staffProfile) {
                $staff->staffProfile->update($profileData);
            } else {
                $profileData['user_id'] = $staff->id;
                StaffProfile::create($profileData);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Staff member updated successfully',
                'data' => $staff->load(['roles', 'staffProfile']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update staff member',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified staff member.
     */
    public function destroy(Request $request, string $id)
    {
        try {
            $currentUser = $request->user();

            // Only admin can delete staff
            if (!$currentUser->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete staff',
                ], 403);
            }

            $staff = User::findOrFail($id);

            // Don't allow deleting facility admin
            if ($staff->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete facility admin',
                ], 403);
            }

            $staff->delete();

            return response()->json([
                'success' => true,
                'message' => 'Staff member deleted successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete staff member',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Assign residents to staff member.
     */
    public function assignResidents(Request $request, string $id)
    {
        try {
            $currentUser = $request->user();

            // Only admin and supervisor can assign residents
            if (!$currentUser->isFacilityAdmin() && !$currentUser->hasRole('supervisor')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to assign residents',
                ], 403);
            }

            $validator = Validator::make($request->all(), [
                'resident_ids' => 'required|array',
                'resident_ids.*' => 'exists:residents,id',
                'is_primary' => 'nullable|array',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $staff = User::findOrFail($id);
            $residentIds = $request->resident_ids;
            $isPrimary = $request->is_primary ?? [];

            // Sync assignments
            $syncData = [];
            foreach ($residentIds as $residentId) {
                $syncData[$residentId] = [
                    'is_primary' => in_array($residentId, $isPrimary),
                    'assigned_at' => now(),
                    'is_active' => true,
                ];
            }

            $staff->assignedResidents()->sync($syncData);

            return response()->json([
                'success' => true,
                'message' => 'Residents assigned successfully',
                'data' => $staff->load('assignedResidents'),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to assign residents',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get staff member's schedule.
     */
    public function getSchedule(Request $request, string $id)
    {
        try {
            $currentUser = $request->user();
            $staff = User::findOrFail($id);

            // Check authorization
            if (!$currentUser->isFacilityAdmin() && !$currentUser->hasRole('supervisor')) {
                if ($currentUser->id != $id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to view this schedule',
                    ], 403);
                }
            }

            $startDate = $request->get('start_date', now()->startOfWeek()->toDateString());
            $endDate = $request->get('end_date', now()->endOfWeek()->toDateString());

            $schedules = StaffSchedule::where('user_id', $id)
                ->whereBetween('schedule_date', [$startDate, $endDate])
                ->orderBy('schedule_date')
                ->orderBy('start_time')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $schedules,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch schedule',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create or update staff member's schedule.
     */
    public function updateSchedule(Request $request, string $id)
    {
        try {
            $currentUser = $request->user();

            // Only admin and supervisor can manage schedules
            if (!$currentUser->isFacilityAdmin() && !$currentUser->hasRole('supervisor')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to manage schedules',
                ], 403);
            }

            $validator = Validator::make($request->all(), [
                'schedule_date' => 'required|date',
                'start_time' => 'required|date_format:H:i',
                'end_time' => 'required|date_format:H:i|after:start_time',
                'shift_type' => 'nullable|in:morning,afternoon,evening,night,custom',
                'status' => 'nullable|in:scheduled,confirmed,completed,cancelled,no_show',
                'notes' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $schedule = StaffSchedule::updateOrCreate(
                [
                    'user_id' => $id,
                    'schedule_date' => $request->schedule_date,
                    'start_time' => $request->start_time,
                ],
                [
                    'end_time' => $request->end_time,
                    'shift_type' => $request->shift_type ?? 'custom',
                    'status' => $request->status ?? 'scheduled',
                    'notes' => $request->notes,
                    'assigned_by' => $currentUser->id,
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'Schedule updated successfully',
                'data' => $schedule,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update schedule',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a staff schedule.
     */
    public function deleteSchedule(Request $request, string $scheduleId)
    {
        try {
            $currentUser = $request->user();

            // Only admin and supervisor can delete schedules
            if (!$currentUser->isFacilityAdmin() && !$currentUser->hasRole('supervisor')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete schedules',
                ], 403);
            }

            $schedule = StaffSchedule::findOrFail($scheduleId);

            // Check if user has permission to delete this schedule
            if (!$currentUser->isFacilityAdmin() && !$currentUser->hasRole('supervisor')) {
                // Supervisors can only delete schedules for their team members
                $scheduleUser = User::findOrFail($schedule->user_id);
                $currentUserBusinessId = $currentUser->businesses()->first()?->id;
                $scheduleUserBusinessId = $scheduleUser->businesses()->first()?->id;

                if ($currentUserBusinessId != $scheduleUserBusinessId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to delete this schedule',
                    ], 403);
                }
            }

            $schedule->delete();

            return response()->json([
                'success' => true,
                'message' => 'Schedule deleted successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete schedule',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get staff member's certifications.
     */
    public function getCertifications(Request $request, string $id)
    {
        try {
            $currentUser = $request->user();
            $staff = User::findOrFail($id);

            // Check authorization
            if (!$currentUser->isFacilityAdmin() && !$currentUser->hasRole('supervisor')) {
                if ($currentUser->id != $id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to view certifications',
                    ], 403);
                }
            }

            $certifications = StaffCertification::where('user_id', $id)
                ->orderBy('expiry_date', 'asc')
                ->get();

            // Check expiry
            foreach ($certifications as $cert) {
                $cert->checkExpiry();
            }

            return response()->json([
                'success' => true,
                'data' => $certifications,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch certifications',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Add or update staff member's certification.
     */
    public function updateCertification(Request $request, string $id)
    {
        try {
            $currentUser = $request->user();
            $staff = User::findOrFail($id);

            // Check authorization
            if (!$currentUser->isFacilityAdmin() && !$currentUser->hasRole('supervisor')) {
                if ($currentUser->id != $id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to update certifications',
                    ], 403);
                }
            }

            $validator = Validator::make($request->all(), [
                'certification_id' => 'nullable|exists:staff_certifications,id',
                'certification_name' => 'required|string|max:255',
                'issuing_organization' => 'nullable|string|max:255',
                'certification_number' => 'nullable|string|max:255',
                'issue_date' => 'nullable|date',
                'expiry_date' => 'nullable|date|after:issue_date',
                'document_path' => 'nullable|string',
                'notes' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $data = $request->only([
                'certification_name', 'issuing_organization', 'certification_number',
                'issue_date', 'expiry_date', 'document_path', 'notes'
            ]);
            $data['user_id'] = $id;

            if ($request->certification_id) {
                $certification = StaffCertification::findOrFail($request->certification_id);
                $certification->update($data);
            } else {
                $certification = StaffCertification::create($data);
            }

            $certification->checkExpiry();

            return response()->json([
                'success' => true,
                'message' => 'Certification updated successfully',
                'data' => $certification,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update certification',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get staff member's performance metrics.
     */
    public function getPerformance(Request $request, string $id)
    {
        try {
            $currentUser = $request->user();
            $staff = User::findOrFail($id);

            // Only admin and supervisor can view performance
            if (!$currentUser->isFacilityAdmin() && !$currentUser->hasRole('supervisor')) {
                if ($currentUser->id != $id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to view performance',
                    ], 403);
                }
            }

            // Calculate performance metrics (placeholder - will be enhanced with actual task data)
            $assignedResidents = $staff->assignedResidents()->count();
            $schedules = $staff->schedules()
                ->where('status', 'completed')
                ->whereBetween('schedule_date', [now()->subDays(30), now()])
                ->count();
            $totalSchedules = $staff->schedules()
                ->whereBetween('schedule_date', [now()->subDays(30), now()])
                ->count();
            $attendanceRate = $totalSchedules > 0 ? ($schedules / $totalSchedules) * 100 : 0;

            return response()->json([
                'success' => true,
                'data' => [
                    'assigned_residents' => $assignedResidents,
                    'completed_shifts' => $schedules,
                    'total_shifts' => $totalSchedules,
                    'attendance_rate' => round($attendanceRate, 2),
                    'certifications_count' => $staff->certifications()->count(),
                    'skills_count' => $staff->skills()->count(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch performance',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
