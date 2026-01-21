<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CarePlan;
use App\Models\Resident;
use App\Services\CarePlanTaskService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class CarePlanController extends Controller
{
    /**
     * Display a listing of care plans.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            $businessId = $user->businesses()->first()?->id;

            $query = CarePlan::with(['resident', 'template', 'creator', 'latestReview']);

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->whereHas('resident', function($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });
            }

            // Staff can only see care plans for their assigned residents
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                $assignedResidentIds = $user->assignedResidents()->pluck('residents.id');
                $query->whereIn('resident_id', $assignedResidentIds);
            }

            // Filter by resident
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by responsible role
            if ($request->has('role')) {
                $query->whereJsonContains('responsible_roles', $request->role);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhereHas('resident', function($q) use ($search) {
                          $q->where('full_name', 'like', "%{$search}%");
                      });
                });
            }

            $perPage = $request->get('per_page', 15);
            $carePlans = $query->orderBy('created_at', 'desc')->paginate($perPage);

            // Ensure JSON fields are properly decoded
            $carePlans->getCollection()->transform(function ($carePlan) {
                // Ensure responsible_roles is an array
                if (is_string($carePlan->responsible_roles)) {
                    $carePlan->responsible_roles = json_decode($carePlan->responsible_roles, true) ?? [];
                }
                // Ensure other JSON fields are arrays
                if (is_string($carePlan->goals)) {
                    $carePlan->goals = json_decode($carePlan->goals, true) ?? [];
                }
                if (is_string($carePlan->interventions)) {
                    $carePlan->interventions = json_decode($carePlan->interventions, true) ?? [];
                }
                if (is_string($carePlan->frequency)) {
                    $carePlan->frequency = json_decode($carePlan->frequency, true) ?? [];
                }
                
                return $carePlan;
            });

            return response()->json([
                'success' => true,
                'data' => $carePlans,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch care plans',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created care plan.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Only facility admin and supervisor can create care plans
        if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only facility admins and supervisors can create care plans.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'resident_id' => 'required|exists:residents,id',
            'template_id' => 'nullable|exists:care_plan_templates,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'goals' => 'required|array|min:1',
            'goals.*.description' => 'required|string',
            'goals.*.target_date' => 'nullable|date',
            'interventions' => 'required|array|min:1',
            'interventions.*.name' => 'required|string',
            'interventions.*.description' => 'nullable|string',
            'interventions.*.frequency' => 'required|string',
            'interventions.*.time' => 'nullable|string',
            'frequency' => 'required|array',
            'frequency.type' => 'required|in:daily,weekly,custom',
            'frequency.days' => 'required_if:frequency.type,weekly|array',
            'frequency.custom_schedule' => 'required_if:frequency.type,custom|array',
            'responsible_roles' => 'required|array|min:1',
            'responsible_roles.*' => 'required|string|in:caregiver,nurse,supervisor,doctor',
            'review_date' => 'nullable|date',
            'next_review_date' => 'nullable|date|after:review_date',
            'status' => 'nullable|in:active,paused,completed,archived',
            'started_at' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            // Check resident access
            $resident = Resident::findOrFail($request->resident_id);
            $businessId = $user->businesses()->first()?->id;
            if (!$user->isFacilityAdmin() && $resident->business_id != $businessId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to create care plan for this resident',
                ], 403);
            }

            $carePlan = CarePlan::create([
                'resident_id' => $request->resident_id,
                'template_id' => $request->template_id,
                'title' => $request->title,
                'description' => $request->description,
                'goals' => $request->goals,
                'interventions' => $request->interventions,
                'frequency' => $request->frequency,
                'responsible_roles' => $request->responsible_roles,
                'review_date' => $request->review_date,
                'next_review_date' => $request->next_review_date,
                'status' => $request->status ?? 'active',
                'started_at' => $request->started_at ?? now(),
                'created_by' => $user->id,
            ]);

            // Generate tasks based on interventions and frequency
            try {
                $taskService = new CarePlanTaskService();
                $taskService->generateTasks($carePlan);
            } catch (\Exception $e) {
                // Log error but don't fail the care plan creation
                \Log::warning('Failed to generate tasks for care plan: ' . $e->getMessage());
            }

            DB::commit();

            $carePlan->load(['resident', 'template', 'creator']);

            return response()->json([
                'success' => true,
                'message' => 'Care plan created successfully',
                'data' => $carePlan,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create care plan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified care plan.
     */
    public function show(Request $request, string $id)
    {
        try {
            $user = $request->user();
            $carePlan = CarePlan::with([
                'resident',
                'template',
                'creator',
                'updater',
                'reviews.reviewer',
                'carePlanTasks'
            ])->findOrFail($id);

            // Check access
            $businessId = $user->businesses()->first()?->id;
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                // Staff can only view care plans for their assigned residents
                $assignedResidentIds = $user->assignedResidents()->pluck('residents.id');
                if (!in_array($carePlan->resident_id, $assignedResidentIds->toArray())) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to view this care plan',
                    ], 403);
                }
            } elseif (!$user->isFacilityAdmin() && $businessId) {
                if ($carePlan->resident->business_id != $businessId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to view this care plan',
                    ], 403);
                }
            }

            // Ensure JSON fields are properly decoded
            if (is_string($carePlan->responsible_roles)) {
                $carePlan->responsible_roles = json_decode($carePlan->responsible_roles, true) ?? [];
            }
            if (is_string($carePlan->goals)) {
                $carePlan->goals = json_decode($carePlan->goals, true) ?? [];
            }
            if (is_string($carePlan->interventions)) {
                $carePlan->interventions = json_decode($carePlan->interventions, true) ?? [];
            }
            if (is_string($carePlan->frequency)) {
                $carePlan->frequency = json_decode($carePlan->frequency, true) ?? [];
            }

            return response()->json([
                'success' => true,
                'data' => $carePlan,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch care plan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified care plan.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        $carePlan = CarePlan::findOrFail($id);

        // Only facility admin and supervisor can update care plans
        if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only facility admins and supervisors can update care plans.',
            ], 403);
        }

        // Check access
        $businessId = $user->businesses()->first()?->id;
        if (!$user->isFacilityAdmin() && $businessId) {
            if ($carePlan->resident->business_id != $businessId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to update this care plan',
                ], 403);
            }
        }

        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'goals' => 'sometimes|required|array|min:1',
            'goals.*.description' => 'required|string',
            'goals.*.target_date' => 'nullable|date',
            'interventions' => 'sometimes|required|array|min:1',
            'interventions.*.name' => 'required|string',
            'interventions.*.description' => 'nullable|string',
            'interventions.*.frequency' => 'required|string',
            'interventions.*.time' => 'nullable|string',
            'frequency' => 'sometimes|required|array',
            'frequency.type' => 'required|in:daily,weekly,custom',
            'frequency.days' => 'required_if:frequency.type,weekly|array',
            'frequency.custom_schedule' => 'required_if:frequency.type,custom|array',
            'responsible_roles' => 'sometimes|required|array|min:1',
            'responsible_roles.*' => 'required|string|in:caregiver,nurse,supervisor,doctor',
            'review_date' => 'nullable|date',
            'next_review_date' => 'nullable|date|after:review_date',
            'status' => 'nullable|in:active,paused,completed,archived',
            'started_at' => 'nullable|date',
            'ended_at' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            $updateData = $request->only([
                'title', 'description', 'goals', 'interventions', 'frequency',
                'responsible_roles', 'review_date', 'next_review_date', 'status',
                'started_at', 'ended_at'
            ]);
            $updateData['updated_by'] = $user->id;

            $carePlan->update($updateData);

            // Regenerate tasks if interventions or frequency changed
            try {
                $taskService = new CarePlanTaskService();
                $taskService->updateTasksForCarePlan($carePlan);
            } catch (\Exception $e) {
                // Log error but don't fail the update
                \Log::warning('Failed to update tasks for care plan: ' . $e->getMessage());
            }

            DB::commit();

            $carePlan->load(['resident', 'template', 'creator', 'updater']);

            return response()->json([
                'success' => true,
                'message' => 'Care plan updated successfully',
                'data' => $carePlan,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update care plan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified care plan.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        $carePlan = CarePlan::findOrFail($id);

        // Only facility admin can delete care plans
        if (!$user->isFacilityAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only facility admins can delete care plans.',
            ], 403);
        }

        try {
            $carePlan->delete();

            return response()->json([
                'success' => true,
                'message' => 'Care plan deleted successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete care plan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
