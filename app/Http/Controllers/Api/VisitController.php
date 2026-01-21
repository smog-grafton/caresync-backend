<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Visit;
use App\Models\VisitTask;
use App\Models\Task;
use App\Models\Resident;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VisitController extends Controller
{
    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
        // Authorization is handled manually in each method using VisitPolicy
    }

    /**
     * Display a listing of visits.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            
            // Check authorization
            if (!$user->can('viewAny', Visit::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view visits',
                ], 403);
            }

            $businessId = $user->businesses()->first()?->id;

            $query = Visit::with(['resident', 'assignedStaff', 'creator', 'visitTasks.task']);

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->whereHas('resident', function($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });
            }

            // Staff can only see visits assigned to them
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                $query->assignedToUser($user->id);
            }

            // Filter by resident
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by date
            if ($request->has('visit_date')) {
                $query->whereDate('visit_date', $request->visit_date);
            }

            // Filter by date range
            if ($request->has('date_from')) {
                $query->where('visit_date', '>=', $request->date_from);
            }
            if ($request->has('date_to')) {
                $query->where('visit_date', '<=', $request->date_to);
            }

            // Filter upcoming visits
            if ($request->has('upcoming') && $request->upcoming == '1') {
                $query->upcoming();
            }

            // Filter completed visits
            if ($request->has('completed') && $request->completed == '1') {
                $query->completed();
            }

            // Filter overdue visits
            if ($request->has('overdue') && $request->overdue == '1') {
                $query->where('visit_date', '<', now()->toDateString())
                    ->whereNotIn('status', ['completed', 'cancelled']);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('notes', 'like', "%{$search}%")
                      ->orWhereHas('resident', function($q) use ($search) {
                          $q->where('full_name', 'like', "%{$search}%");
                      });
                });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'visit_date');
            $sortOrder = $request->get('sort_order', 'asc');
            $query->orderBy($sortBy, $sortOrder);

            $perPage = $request->get('per_page', 15);
            $visits = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $visits,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch visits: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch visits',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created visit.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('create', Visit::class)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to create visits',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'resident_id' => 'required|exists:residents,id',
            'visit_date' => 'required|date',
            'start_time' => 'required|string',
            'end_time' => 'nullable|string',
            'notes' => 'nullable|string',
            'staff_ids' => 'nullable|array',
            'staff_ids.*' => 'exists:users,id',
            'task_ids' => 'nullable|array',
            'task_ids.*' => 'exists:tasks,id',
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
                    'message' => 'Unauthorized to create visit for this resident',
                ], 403);
            }

            $visit = Visit::create([
                'resident_id' => $request->resident_id,
                'visit_date' => $request->visit_date,
                'start_time' => $request->start_time,
                'end_time' => $request->end_time,
                'notes' => $request->notes,
                'created_by' => $user->id,
            ]);

            // Assign staff
            if ($request->has('staff_ids') && is_array($request->staff_ids)) {
                $staffData = [];
                foreach ($request->staff_ids as $index => $staffId) {
                    $staffData[$staffId] = [
                        'role' => $index === 0 ? 'primary' : 'assistant',
                        'assigned_by' => $user->id,
                        'assigned_at' => now(),
                    ];
                }
                $visit->assignedStaff()->sync($staffData);
                
                // Create notifications for assigned staff
                try {
                    $this->notificationService->notifyVisitAssigned(
                        $visit->id,
                        $request->staff_ids,
                        $user->id
                    );
                } catch (\Exception $e) {
                    Log::warning('Failed to create notification for visit assignment: ' . $e->getMessage());
                }
            }

            // Attach tasks
            if ($request->has('task_ids') && is_array($request->task_ids)) {
                foreach ($request->task_ids as $taskId) {
                    VisitTask::create([
                        'visit_id' => $visit->id,
                        'task_id' => $taskId,
                        'status' => 'pending',
                    ]);
                }
            }

            DB::commit();

            $visit->load(['resident', 'assignedStaff', 'creator', 'visitTasks.task']);

            return response()->json([
                'success' => true,
                'message' => 'Visit created successfully',
                'data' => $visit,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create visit: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create visit',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified visit.
     */
    public function show(Request $request, Visit $visit)
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('view', $visit)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this visit',
                ], 403);
            }

            $visit->load([
                'resident',
                'assignedStaff',
                'creator',
                'completedByUser',
                'visitTasks.task',
                'visitTasks.completedByUser',
                'incidents.reportedBy'
            ]);

            return response()->json([
                'success' => true,
                'data' => $visit,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch visit: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch visit',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified visit.
     */
    public function update(Request $request, Visit $visit)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('update', $visit)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update this visit',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'visit_date' => 'sometimes|date',
            'start_time' => 'sometimes|string',
            'end_time' => 'nullable|string',
            'status' => 'sometimes|in:scheduled,in_progress,completed,cancelled,no_show',
            'notes' => 'nullable|string',
            'completion_notes' => 'nullable|string',
            'staff_ids' => 'nullable|array',
            'staff_ids.*' => 'exists:users,id',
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

            // Update visit fields
            $visit->fill($request->only([
                'visit_date',
                'start_time',
                'end_time',
                'status',
                'notes',
                'completion_notes',
            ]));

            // Handle completion
            if ($request->has('status') && $request->status === 'completed') {
                $visit->completed_by = $user->id;
                $visit->completed_at = now();
            }

            $visit->save();

            // Update staff assignments if provided
            if ($request->has('staff_ids')) {
                $oldStaffIds = $visit->assignedStaff()->pluck('users.id')->toArray();
                $newStaffIds = $request->staff_ids;
                
                $staffData = [];
                foreach ($newStaffIds as $index => $staffId) {
                    $staffData[$staffId] = [
                        'role' => $index === 0 ? 'primary' : 'assistant',
                        'assigned_by' => $user->id,
                        'assigned_at' => now(),
                    ];
                }
                $visit->assignedStaff()->sync($staffData);
                
                // Notify newly assigned staff
                $newlyAssigned = array_diff($newStaffIds, $oldStaffIds);
                if (!empty($newlyAssigned)) {
                    try {
                        $this->notificationService->notifyVisitAssigned(
                            $visit->id,
                            array_values($newlyAssigned),
                            $user->id
                        );
                    } catch (\Exception $e) {
                        Log::warning('Failed to create notification for visit assignment: ' . $e->getMessage());
                    }
                }
            }

            DB::commit();

            $visit->load(['resident', 'assignedStaff', 'creator', 'visitTasks.task']);

            return response()->json([
                'success' => true,
                'message' => 'Visit updated successfully',
                'data' => $visit,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update visit: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update visit',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified visit.
     */
    public function destroy(Request $request, Visit $visit)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('delete', $visit)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to delete this visit',
            ], 403);
        }

        try {
            $visit->delete();

            return response()->json([
                'success' => true,
                'message' => 'Visit deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete visit: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete visit',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Assign staff to visit.
     */
    public function assignStaff(Request $request, Visit $visit)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('assignStaff', $visit)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to assign staff to this visit',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'staff_ids' => 'required|array|min:1',
            'staff_ids.*' => 'exists:users,id',
            'roles' => 'nullable|array',
            'roles.*' => 'in:primary,assistant,observer',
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

            $staffData = [];
            foreach ($request->staff_ids as $index => $staffId) {
                $role = $request->has('roles') && isset($request->roles[$index])
                    ? $request->roles[$index]
                    : ($index === 0 ? 'primary' : 'assistant');
                
                $staffData[$staffId] = [
                    'role' => $role,
                    'assigned_by' => $user->id,
                    'assigned_at' => now(),
                ];
            }

            $visit->assignedStaff()->sync($staffData);

            // Create notifications for assigned staff
            try {
                $this->notificationService->notifyVisitAssigned(
                    $visit->id,
                    $request->staff_ids,
                    $user->id
                );
            } catch (\Exception $e) {
                // Log but don't fail the assignment
                Log::warning('Failed to create notification for visit assignment: ' . $e->getMessage());
            }

            DB::commit();

            $visit->load('assignedStaff');

            return response()->json([
                'success' => true,
                'message' => 'Staff assigned successfully',
                'data' => $visit,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to assign staff: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to assign staff',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Add tasks to visit.
     */
    public function addTasks(Request $request, Visit $visit)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('update', $visit)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to add tasks to this visit',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'task_ids' => 'required|array',
            'task_ids.*' => 'exists:tasks,id',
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

            foreach ($request->task_ids as $taskId) {
                // Check if task is already linked
                if (!$visit->visitTasks()->where('task_id', $taskId)->exists()) {
                    VisitTask::create([
                        'visit_id' => $visit->id,
                        'task_id' => $taskId,
                        'status' => 'pending',
                    ]);
                }
            }

            DB::commit();

            $visit->load('visitTasks.task');

            return response()->json([
                'success' => true,
                'message' => 'Tasks added successfully',
                'data' => $visit,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to add tasks: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to add tasks',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update task status in visit.
     */
    public function updateTaskStatus(Request $request, Visit $visit, $taskId)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('update', $visit)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update tasks in this visit',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:pending,in_progress,completed,skipped',
            'notes' => 'nullable|string',
            'evidence' => 'nullable|array',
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

            $visitTask = $visit->visitTasks()->where('task_id', $taskId)->firstOrFail();

            $visitTask->status = $request->status;
            $visitTask->notes = $request->notes;
            $visitTask->evidence = $request->evidence;

            if ($request->status === 'completed') {
                $visitTask->completed_by = $user->id;
                $visitTask->completed_at = now();
            } else {
                $visitTask->completed_by = null;
                $visitTask->completed_at = null;
            }

            // If all tasks are completed, optionally update the task itself
            if ($request->status === 'completed') {
                $task = $visitTask->task;
                $allCompleted = $task->visitTasks()
                    ->where('status', '!=', 'completed')
                    ->doesntExist();
                
                if ($allCompleted) {
                    $task->status = 'completed';
                    $task->save();
                }
            }

            $visitTask->save();

            DB::commit();

            $visitTask->load(['task', 'completedByUser']);

            return response()->json([
                'success' => true,
                'message' => 'Task status updated successfully',
                'data' => $visitTask,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update task status: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update task status',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Complete visit.
     */
    public function complete(Request $request, Visit $visit)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('complete', $visit)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to complete this visit',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'completion_notes' => 'nullable|string',
            'evidence' => 'nullable|array',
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

            $visit->status = 'completed';
            $visit->completed_by = $user->id;
            $visit->completed_at = now();
            $visit->completion_notes = $request->completion_notes;
            
            if ($request->has('evidence')) {
                $visit->evidence = $request->evidence;
            }

            $visit->save();

            DB::commit();

            $visit->load(['resident', 'assignedStaff', 'completedByUser', 'visitTasks.task']);

            return response()->json([
                'success' => true,
                'message' => 'Visit completed successfully',
                'data' => $visit,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to complete visit: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to complete visit',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Upload evidence for a visit.
     */
    public function uploadEvidence(Request $request, Visit $visit)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('update', $visit)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to upload evidence for this visit',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'files' => 'required|array',
            'files.*' => 'file|mimes:jpeg,jpg,png,pdf|max:10240', // 10MB max
            'notes' => 'nullable|string',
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

            $evidence = $visit->evidence ?? [];
            $photos = $evidence['photos'] ?? [];

            // Store uploaded files
            foreach ($request->file('files') as $file) {
                $path = $file->store('visits/evidence', 'public');
                $photos[] = asset('storage/' . $path);
            }

            $evidence['photos'] = $photos;
            if ($request->has('notes')) {
                $evidence['notes'] = $request->notes;
            }

            $visit->evidence = $evidence;
            $visit->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Evidence uploaded successfully',
                'data' => $visit,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to upload evidence: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload evidence',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
