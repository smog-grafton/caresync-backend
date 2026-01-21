<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskLog;
use App\Models\Resident;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class TaskController extends Controller
{
    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
        // Authorization is handled manually in each method using TaskPolicy
    }

    /**
     * Display a listing of tasks.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            
            // Check authorization
            if (!$user->can('viewAny', Task::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view tasks',
                ], 403);
            }

            $businessId = $user->businesses()->first()?->id;

            $query = Task::with(['resident', 'carePlan', 'assignedUser', 'creator']);

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->whereHas('resident', function($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });
            }

            // Staff can only see tasks assigned to them
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                $query->where(function($q) use ($user) {
                    $q->where('assigned_user_id', $user->id)
                      ->orWhere(function($q2) use ($user) {
                          $userRoles = $user->roles()->pluck('slug')->toArray();
                          $q2->whereIn('assigned_role', $userRoles);
                      });
                });
            }

            // Filter by resident
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            // Filter by care plan
            if ($request->has('care_plan_id')) {
                $query->where('care_plan_id', $request->care_plan_id);
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by priority
            if ($request->has('priority')) {
                $query->where('priority', $request->priority);
            }

            // Filter by assigned user
            if ($request->has('assigned_user_id')) {
                $query->where('assigned_user_id', $request->assigned_user_id);
            }

            // Filter by assigned role
            if ($request->has('assigned_role')) {
                $query->where('assigned_role', $request->assigned_role);
            }

            // Filter overdue tasks
            if ($request->has('overdue') && $request->overdue == '1') {
                $query->overdue();
            }

            // Filter due today
            if ($request->has('due_today') && $request->due_today == '1') {
                $query->whereDate('due_date', today());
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

            // Sorting
            $sortBy = $request->get('sort_by', 'due_date');
            $sortOrder = $request->get('sort_order', 'asc');
            $query->orderBy($sortBy, $sortOrder);

            $perPage = $request->get('per_page', 15);
            $tasks = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $tasks,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch tasks: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch tasks',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created task.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('create', Task::class)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to create tasks',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'resident_id' => 'required|exists:residents,id',
            'care_plan_id' => 'nullable|exists:care_plans,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'assigned_user_id' => 'nullable|exists:users,id',
            'assigned_role' => 'nullable|string|in:caregiver,nurse,supervisor,doctor',
            'due_date' => 'required|date',
            'priority' => 'nullable|in:low,normal,high,urgent',
            'status' => 'nullable|in:pending,in_progress,completed,missed',
            'proof' => 'nullable|array',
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
                    'message' => 'Unauthorized to create task for this resident',
                ], 403);
            }

            $task = Task::create([
                'resident_id' => $request->resident_id,
                'care_plan_id' => $request->care_plan_id,
                'title' => $request->title,
                'description' => $request->description,
                'assigned_user_id' => $request->assigned_user_id,
                'assigned_role' => $request->assigned_role,
                'due_date' => $request->due_date,
                'priority' => $request->priority ?? 'normal',
                'status' => $request->status ?? 'pending',
                'proof' => $request->proof,
                'created_by' => $user->id,
            ]);

            // Log task creation
            TaskLog::create([
                'task_id' => $task->id,
                'user_id' => $user->id,
                'action' => 'created',
                'notes' => 'Task created',
                'created_at' => now(),
            ]);

            // Create notification for assigned user
            if ($task->assigned_user_id) {
                try {
                    $this->notificationService->createNotification(
                        type: 'task_assigned',
                        title: 'New Task Assigned',
                        message: "You have been assigned a new task: {$task->title}",
                        targets: ['user_ids' => [$task->assigned_user_id]],
                        data: [
                            'entity_type' => 'task',
                            'entity_id' => $task->id,
                            'action_url' => "/apps/tasks/view/{$task->id}"
                        ],
                        icon: 'tabler-checklist',
                        color: 'info',
                        createdBy: $user->id
                    );
                } catch (\Exception $e) {
                    Log::warning('Failed to create notification for task assignment: ' . $e->getMessage());
                }
            }

            DB::commit();

            $task->load(['resident', 'carePlan', 'assignedUser', 'creator']);

            return response()->json([
                'success' => true,
                'message' => 'Task created successfully',
                'data' => $task,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create task: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create task',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified task.
     */
    public function show(Request $request, Task $task)
    {
        try {
            // Check authorization
            if (!$request->user()->can('view', $task)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this task',
                ], 403);
            }

            $task->load([
                'resident',
                'carePlan',
                'assignedUser',
                'creator',
                'logs.user'
            ]);

            return response()->json([
                'success' => true,
                'data' => $task,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch task: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch task',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified task.
     */
    public function update(Request $request, Task $task)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('update', $task)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update this task',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'assigned_user_id' => 'nullable|exists:users,id',
            'assigned_role' => 'nullable|string|in:caregiver,nurse,supervisor,doctor',
            'due_date' => 'sometimes|required|date',
            'priority' => 'nullable|in:low,normal,high,urgent',
            'status' => 'nullable|in:pending,in_progress,completed,missed',
            'proof' => 'nullable|array',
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

            $oldStatus = $task->status;
            $oldAssignedUserId = $task->assigned_user_id;
            $changes = [];

            // Track changes for logging
            foreach ($request->only(['title', 'description', 'assigned_user_id', 'assigned_role', 'due_date', 'priority', 'status', 'proof']) as $key => $value) {
                if ($task->$key != $value) {
                    $changes[$key] = [
                        'old' => $task->$key,
                        'new' => $value
                    ];
                }
            }

            $task->update($request->only([
                'title', 'description', 'assigned_user_id', 'assigned_role',
                'due_date', 'priority', 'status', 'proof'
            ]));

            // Create notification if task was reassigned
            if ($request->has('assigned_user_id') && 
                $request->assigned_user_id != $oldAssignedUserId && 
                $request->assigned_user_id) {
                try {
                    $this->notificationService->createNotification(
                        type: 'task_assigned',
                        title: 'Task Reassigned',
                        message: "A task has been reassigned to you: {$task->title}",
                        targets: ['user_ids' => [$request->assigned_user_id]],
                        data: [
                            'entity_type' => 'task',
                            'entity_id' => $task->id,
                            'action_url' => "/apps/tasks/view/{$task->id}"
                        ],
                        icon: 'tabler-checklist',
                        color: 'info',
                        createdBy: $user->id
                    );
                } catch (\Exception $e) {
                    Log::warning('Failed to create notification for task reassignment: ' . $e->getMessage());
                }
            }

            // Log task update
            $action = $request->status && $request->status !== $oldStatus 
                ? 'status_changed' 
                : 'updated';

            TaskLog::create([
                'task_id' => $task->id,
                'user_id' => $user->id,
                'action' => $action,
                'notes' => $request->notes ?? null,
                'changes' => !empty($changes) ? $changes : null,
                'created_at' => now(),
            ]);

            DB::commit();

            $task->load(['resident', 'carePlan', 'assignedUser', 'creator']);

            return response()->json([
                'success' => true,
                'message' => 'Task updated successfully',
                'data' => $task,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update task: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update task',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified task.
     */
    public function destroy(Request $request, Task $task)
    {
        try {
            // Check authorization
            if (!$request->user()->can('delete', $task)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete this task',
                ], 403);
            }

            // Log deletion before deleting
            TaskLog::create([
                'task_id' => $task->id,
                'user_id' => $request->user()->id,
                'action' => 'deleted',
                'notes' => 'Task deleted',
                'created_at' => now(),
            ]);

            $task->delete();

            return response()->json([
                'success' => true,
                'message' => 'Task deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete task: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete task',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mark task as completed
     */
    public function complete(Request $request, Task $task)
    {
        $user = $request->user();

        // Check if user can update this task
        if (!$request->user()->can('update', $task)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to complete this task',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'proof' => 'nullable|array',
            'proof.notes' => 'nullable|string',
            'proof.attachments' => 'nullable|array',
            'proof.attachments.*.type' => 'nullable|string|in:photo,file',
            'proof.attachments.*.name' => 'nullable|string',
            'proof.attachments.*.url' => 'nullable|string',
            'proof.attachments.*.size' => 'nullable|integer',
            'proof.attachments.*.mime_type' => 'nullable|string',
            'proof.completed_at' => 'nullable|date',
            'notes' => 'nullable|string', // Legacy support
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

            // Prepare proof data
            $proofData = $request->proof ?? [];
            
            // If notes is provided separately (legacy support), merge it
            if ($request->has('notes') && $request->notes) {
                $proofData['notes'] = $request->notes;
            }
            
            // Ensure completed_at is set
            if (!isset($proofData['completed_at'])) {
                $proofData['completed_at'] = now()->toISOString();
            }
            
            // Set completed_by to current user
            $proofData['completed_by'] = $user->id;
            $proofData['completed_by_name'] = $user->name;

            $task->update([
                'status' => 'completed',
                'proof' => $proofData,
            ]);

            // Log completion
            TaskLog::create([
                'task_id' => $task->id,
                'user_id' => $user->id,
                'action' => 'completed',
                'notes' => $request->notes ?? 'Task marked as completed',
                'created_at' => now(),
            ]);

            DB::commit();

            $task->load(['resident', 'carePlan', 'assignedUser', 'creator']);

            return response()->json([
                'success' => true,
                'message' => 'Task marked as completed',
                'data' => $task,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to complete task: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to complete task',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
