<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Incident;
use App\Models\IncidentReview;
use App\Models\IncidentEvidence;
use App\Models\Resident;
use App\Services\IncidentService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class IncidentController extends Controller
{
    protected $incidentService;
    protected $notificationService;

    public function __construct(IncidentService $incidentService, NotificationService $notificationService)
    {
        $this->incidentService = $incidentService;
        $this->notificationService = $notificationService;
    }

    /**
     * Display a listing of incidents.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            
            // Check authorization
            if (!$user->can('viewAny', Incident::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view incidents',
                ], 403);
            }

            $businessId = $user->businesses()->first()?->id;

            $query = Incident::with(['resident', 'reportedBy', 'reviews.reviewedBy']);

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->whereHas('resident', function($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });
            }

            // Staff can only see incidents they reported or for their assigned residents
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                $query->where(function($q) use ($user) {
                    $q->where('reported_by_user_id', $user->id)
                      ->orWhereHas('resident', function($q2) use ($user) {
                          $q2->whereHas('assignedUsers', function($q3) use ($user) {
                              $q3->where('users.id', $user->id);
                          });
                      });
                });
            }

            // Filter by resident
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by severity
            if ($request->has('severity')) {
                $query->where('severity', $request->severity);
            }

            // Filter by type
            if ($request->has('type')) {
                $query->where('type', $request->type);
            }

            // Filter by date range
            if ($request->has('date_from')) {
                $query->whereDate('occurred_at', '>=', $request->date_from);
            }
            if ($request->has('date_to')) {
                $query->whereDate('occurred_at', '<=', $request->date_to);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('description', 'like', "%{$search}%")
                      ->orWhere('location', 'like', "%{$search}%")
                      ->orWhereHas('resident', function($q) use ($search) {
                          $q->where('full_name', 'like', "%{$search}%");
                      });
                });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'occurred_at');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            $perPage = $request->get('per_page', 15);
            $incidents = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $incidents,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch incidents: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch incidents',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created incident.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('create', Incident::class)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to create incidents',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'resident_id' => 'required|exists:residents,id',
            'visit_id' => 'nullable|exists:visits,id',
            'type' => 'required|in:fall,manual_handling,medication_error,safeguarding_concern,environmental_hazard,behavioural_incident,injury_wound,near_miss,other',
            'severity' => 'required|in:low,medium,high,critical',
            'description' => 'required|string',
            'occurred_at' => 'required|date',
            'location' => 'nullable|string|max:255',
            'observed' => 'nullable|boolean',
            'metadata' => 'nullable|array',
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
                    'message' => 'Unauthorized to create incident for this resident',
                ], 403);
            }

            $incident = Incident::create([
                'resident_id' => $request->resident_id,
                'visit_id' => $request->visit_id,
                'reported_by_user_id' => $user->id,
                'type' => $request->type,
                'severity' => $request->severity,
                'status' => 'reported',
                'description' => $request->description,
                'occurred_at' => $request->occurred_at,
                'location' => $request->location,
                'observed' => $request->observed ?? false,
                'metadata' => $request->metadata,
            ]);

            // Create notifications for relevant users
            try {
                $targets = [];
                
                // Notify supervisors and admins
                if ($incident->severity === 'critical' || $incident->severity === 'high') {
                    $targets['roles'] = ['supervisor', 'facility_admin'];
                } else {
                    $targets['roles'] = ['supervisor'];
                }
                
                // Notify staff assigned to the resident
                $targets['assigned_to_resident'] = $incident->resident_id;
                
                $this->notificationService->notifyIncidentReported(
                    $incident->id,
                    $targets,
                    $user->id
                );
            } catch (\Exception $e) {
                // Log but don't fail the incident creation
                Log::warning('Failed to create notification for incident: ' . $e->getMessage());
            }

            DB::commit();

            $incident->load(['resident', 'reportedBy']);

            return response()->json([
                'success' => true,
                'message' => 'Incident reported successfully',
                'data' => $incident,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create incident: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create incident',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified incident.
     */
    public function show(Request $request, Incident $incident)
    {
        try {
            // Check authorization
            if (!$request->user()->can('view', $incident)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this incident',
                ], 403);
            }

            $incident->load([
                'resident',
                'visit',
                'reportedBy',
                'reviews.reviewedBy',
                'latestReview.reviewedBy',
                'evidence.uploadedBy',
                'tasks.assignedUser',
                'tasks.creator',
            ]);

            return response()->json([
                'success' => true,
                'data' => $incident,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch incident: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch incident',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified incident.
     */
    public function update(Request $request, Incident $incident)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('update', $incident)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update this incident',
            ], 403);
        }

            $validator = Validator::make($request->all(), [
            'visit_id' => 'nullable|exists:visits,id',
            'type' => 'sometimes|in:fall,manual_handling,medication_error,safeguarding_concern,environmental_hazard,behavioural_incident,injury_wound,near_miss,other',
            'severity' => 'sometimes|in:low,medium,high,critical',
            'status' => 'sometimes|in:reported,under_review,actioned,closed',
            'description' => 'sometimes|required|string',
            'occurred_at' => 'sometimes|required|date',
            'location' => 'nullable|string|max:255',
            'observed' => 'nullable|boolean',
            'metadata' => 'nullable|array',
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

            $incident->update($request->only([
                'visit_id', 'type', 'severity', 'status', 'description', 
                'occurred_at', 'location', 'observed', 'metadata'
            ]));

            DB::commit();

            $incident->load(['resident', 'reportedBy']);

            return response()->json([
                'success' => true,
                'message' => 'Incident updated successfully',
                'data' => $incident,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update incident: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update incident',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified incident.
     */
    public function destroy(Request $request, Incident $incident)
    {
        try {
            // Check authorization
            if (!$request->user()->can('delete', $incident)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete this incident',
                ], 403);
            }

            $incident->delete();

            return response()->json([
                'success' => true,
                'message' => 'Incident deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete incident: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete incident',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create a review for an incident
     */
    public function storeReview(Request $request, Incident $incident)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('review', $incident)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to review this incident',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'actions_taken' => 'nullable|string',
            'lessons_learned' => 'nullable|string',
            'external_reported' => 'nullable|boolean',
            'external_reporting_body' => 'nullable|string|max:255',
            'recommendations' => 'nullable|array',
            'requires_care_plan_update' => 'nullable|boolean',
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

            $review = IncidentReview::create([
                'incident_id' => $incident->id,
                'reviewed_by_user_id' => $user->id,
                'actions_taken' => $request->actions_taken,
                'lessons_learned' => $request->lessons_learned,
                'external_reported' => $request->external_reported ?? false,
                'external_reporting_body' => $request->external_reporting_body,
                'recommendations' => $request->recommendations,
                'requires_care_plan_update' => $request->requires_care_plan_update ?? false,
            ]);

            // Update incident status
            $incident->update(['status' => 'under_review']);

            DB::commit();

            $review->load('reviewedBy');

            return response()->json([
                'success' => true,
                'message' => 'Review created successfully',
                'data' => $review,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create review: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create review',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get reviews for an incident
     */
    public function getReviews(Request $request, Incident $incident)
    {
        try {
            if (!$request->user()->can('view', $incident)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this incident',
                ], 403);
            }

            $reviews = $incident->reviews()->with('reviewedBy')->latest()->get();

            return response()->json([
                'success' => true,
                'data' => $reviews,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch reviews: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch reviews',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Upload evidence for an incident
     */
    public function uploadEvidence(Request $request, Incident $incident)
    {
        $user = $request->user();

        if (!$user->can('view', $incident)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to upload evidence for this incident',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'file' => 'required|file|max:10240', // 10MB max
            'note' => 'nullable|string',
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

            $file = $request->file('file');
            $path = $file->store('incidents/evidence', 'public');
            
            $evidence = IncidentEvidence::create([
                'incident_id' => $incident->id,
                'uploaded_by_user_id' => $user->id,
                'file_path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'file_type' => $file->getMimeType(),
                'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
                'note' => $request->note,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Evidence uploaded successfully',
                'data' => $evidence,
            ], 201);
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

    /**
     * Generate tasks from incident
     */
    public function generateTasks(Request $request, Incident $incident)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('generateTasks', $incident)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to generate tasks from this incident',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'tasks' => 'required|array|min:1',
            'tasks.*.title' => 'required|string|max:255',
            'tasks.*.description' => 'nullable|string',
            'tasks.*.assigned_user_id' => 'nullable|exists:users,id',
            'tasks.*.assigned_role' => 'nullable|string|in:caregiver,nurse,supervisor,doctor',
            'tasks.*.due_date' => 'required|date',
            'tasks.*.priority' => 'nullable|in:low,normal,high,urgent',
            'tasks.*.task_type' => 'nullable|in:corrective_action,preventive_measure,follow_up,review',
            'tasks.*.care_plan_id' => 'nullable|exists:care_plans,id',
            'use_defaults' => 'nullable|boolean', // If true, generate default tasks based on incident type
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

            $taskIds = [];

            if ($request->use_defaults) {
                // Generate default tasks based on incident type
                $taskIds = $this->incidentService->generateDefaultTasks($incident, $user->id);
            } else {
                // Generate custom tasks
                $taskIds = $this->incidentService->generateTasks($incident, $request->tasks, $user->id);
            }

            // Update incident status
            if ($incident->status === 'reported' || $incident->status === 'under_review') {
                $incident->update(['status' => 'actioned']);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Tasks generated successfully',
                'data' => [
                    'task_ids' => $taskIds,
                    'count' => count($taskIds),
                ],
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to generate tasks: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate tasks',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Close an incident
     */
    public function close(Request $request, Incident $incident)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('close', $incident)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to close this incident',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'review_id' => 'required|exists:incident_reviews,id',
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

            $review = IncidentReview::findOrFail($request->review_id);
            $review->update([
                'signed_off_at' => now(),
            ]);

            $incident->update(['status' => 'closed']);

            DB::commit();

            $incident->load(['resident', 'reportedBy', 'reviews.reviewedBy']);
            
            return response()->json([
                'success' => true,
                'message' => 'Incident closed successfully',
                'data' => $incident,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to close incident: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to close incident',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get analytics data for incidents
     */
    public function analytics(Request $request)
    {
        $user = $request->user();

        if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to view analytics',
            ], 403);
        }

        try {
            $businessId = $user->businesses()->first()?->id;

            $query = Incident::query();

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->whereHas('resident', function($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });
            }

            // Date range filter
            if ($request->has('date_from')) {
                $query->whereDate('occurred_at', '>=', $request->date_from);
            }
            if ($request->has('date_to')) {
                $query->whereDate('occurred_at', '<=', $request->date_to);
            }

            $totalIncidents = $query->count();
            $byType = $query->selectRaw('type, COUNT(*) as count')
                ->groupBy('type')
                ->pluck('count', 'type')
                ->toArray();
            $bySeverity = $query->selectRaw('severity, COUNT(*) as count')
                ->groupBy('severity')
                ->pluck('count', 'severity')
                ->toArray();
            $byStatus = $query->selectRaw('status, COUNT(*) as count')
                ->groupBy('status')
                ->pluck('count', 'status')
                ->toArray();

            // Trend over time (last 30 days)
            $trend = $query->selectRaw('DATE(occurred_at) as date, COUNT(*) as count')
                ->whereDate('occurred_at', '>=', now()->subDays(30))
                ->groupBy('date')
                ->orderBy('date')
                ->get()
                ->pluck('count', 'date')
                ->toArray();

            // Top residents by incidents
            $topResidents = $query->selectRaw('resident_id, COUNT(*) as count')
                ->with('resident:id,full_name')
                ->groupBy('resident_id')
                ->orderByDesc('count')
                ->limit(10)
                ->get()
                ->map(function($item) {
                    return [
                        'resident_id' => $item->resident_id,
                        'resident_name' => $item->resident->full_name ?? 'Unknown',
                        'count' => $item->count,
                    ];
                });

            // Tasks generated from incidents
            $tasksGenerated = \App\Models\IncidentTask::whereHas('incident', function($q) use ($businessId, $user) {
                if (!$user->isFacilityAdmin() && $businessId) {
                    $q->whereHas('resident', function($q2) use ($businessId) {
                        $q2->where('business_id', $businessId);
                    });
                }
            })->count();

            $tasksCompleted = \App\Models\IncidentTask::whereHas('task', function($q) {
                $q->where('status', 'completed');
            })->whereHas('incident', function($q) use ($businessId, $user) {
                if (!$user->isFacilityAdmin() && $businessId) {
                    $q->whereHas('resident', function($q2) use ($businessId) {
                        $q2->where('business_id', $businessId);
                    });
                }
            })->count();

            return response()->json([
                'success' => true,
                'data' => [
                    'total_incidents' => $totalIncidents,
                    'by_type' => $byType,
                    'by_severity' => $bySeverity,
                    'by_status' => $byStatus,
                    'trend' => $trend,
                    'top_residents' => $topResidents,
                    'tasks' => [
                        'generated' => $tasksGenerated,
                        'completed' => $tasksCompleted,
                        'completion_rate' => $tasksGenerated > 0 ? round(($tasksCompleted / $tasksGenerated) * 100, 2) : 0,
                    ],
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch analytics: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch analytics',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
