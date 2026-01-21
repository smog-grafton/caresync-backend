<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Handover;
use App\Services\HandoverService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class HandoverController extends Controller
{
    protected $handoverService;

    public function __construct(HandoverService $handoverService)
    {
        $this->handoverService = $handoverService;
    }

    /**
     * Display a listing of handovers
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Ensure roles are loaded for policy checks
            if (!$user->relationLoaded('roles')) {
                $user->load('roles');
            }

            // Check authorization
            if (!$user->can('viewAny', Handover::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view handovers',
                ], 403);
            }

            $businessId = $user->businesses()->first()?->id;

            $query = Handover::with(['resident', 'fromStaff', 'toStaff', 'acknowledgedByUser']);

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->where('business_id', $businessId);
            }

            // Staff can only see handovers they're involved in or for assigned residents
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                $query->where(function ($q) use ($user) {
                    $q->where('from_staff_id', $user->id)
                      ->orWhere('to_staff_id', $user->id)
                      ->orWhereHas('resident', function ($r) use ($user) {
                          $r->whereHas('assignedUsers', function ($au) use ($user) {
                              $au->where('users.id', $user->id);
                          });
                      });
                });
            }

            // Filters
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            if ($request->has('from_staff_id')) {
                $query->where('from_staff_id', $request->from_staff_id);
            }

            if ($request->has('to_staff_id')) {
                $query->where('to_staff_id', $request->to_staff_id);
            }

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('shift_type')) {
                $query->where('shift_type', $request->shift_type);
            }

            if ($request->has('date_from')) {
                $query->whereDate('shift_start', '>=', $request->date_from);
            }

            if ($request->has('date_to')) {
                $query->whereDate('shift_end', '<=', $request->date_to);
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'shift_start');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            $perPage = $request->get('per_page', 15);
            $handovers = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $handovers,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch handovers: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch handovers',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created handover
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Ensure roles are loaded for policy checks
            if (!$user->relationLoaded('roles')) {
                $user->load('roles');
            }

            // Check authorization
            if (!$user->can('create', Handover::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to create handovers',
                ], 403);
            }

            // Validate request
            $validated = $request->validate([
                'resident_id' => 'required|exists:residents,id',
                'visit_id' => 'nullable|exists:visits,id',
                'to_staff_id' => 'nullable|exists:users,id',
                'shift_start' => 'required|date',
                'shift_end' => 'required|date|after:shift_start',
                'shift_type' => 'required|in:morning,afternoon,evening,night,custom',
                'summary_notes' => 'nullable|string',
            ]);

            $businessId = $user->businesses()->first()?->id;

            // Create handover with aggregated data
            $handover = $this->handoverService->createHandoverWithAggregation([
                'resident_id' => $validated['resident_id'],
                'visit_id' => $validated['visit_id'] ?? null,
                'from_staff_id' => $user->id,
                'to_staff_id' => $validated['to_staff_id'] ?? null,
                'business_id' => $businessId,
                'shift_start' => $validated['shift_start'],
                'shift_end' => $validated['shift_end'],
                'shift_type' => $validated['shift_type'],
                'summary_notes' => $validated['summary_notes'] ?? null,
            ]);

            return response()->json([
                'success' => true,
                'data' => $handover->load(['resident', 'fromStaff', 'toStaff']),
                'message' => 'Handover created successfully',
            ], 201);
        } catch (\Exception $e) {
            Log::error('Failed to create handover: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create handover',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified handover
     */
    public function show(Request $request, Handover $handover): JsonResponse
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('view', $handover)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this handover',
                ], 403);
            }

            return response()->json([
                'success' => true,
                'data' => $handover->load(['resident', 'fromStaff', 'toStaff', 'visit', 'acknowledgedByUser']),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch handover: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch handover',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified handover
     */
    public function update(Request $request, Handover $handover): JsonResponse
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('update', $handover)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to update this handover',
                ], 403);
            }

            // Validate request
            $validated = $request->validate([
                'to_staff_id' => 'nullable|exists:users,id',
                'summary_notes' => 'nullable|string',
                'shift_type' => 'nullable|in:morning,afternoon,evening,night,custom',
            ]);

            $handover->update($validated);

            return response()->json([
                'success' => true,
                'data' => $handover->load(['resident', 'fromStaff', 'toStaff']),
                'message' => 'Handover updated successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to update handover: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update handover',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Acknowledge a handover
     */
    public function acknowledge(Request $request, Handover $handover): JsonResponse
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('acknowledge', $handover)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to acknowledge this handover',
                ], 403);
            }

            $validated = $request->validate([
                'acknowledgment_notes' => 'nullable|string',
            ]);

            $handover->acknowledge($user->id, $validated['acknowledgment_notes'] ?? null);

            return response()->json([
                'success' => true,
                'data' => $handover->load(['resident', 'fromStaff', 'toStaff', 'acknowledgedByUser']),
                'message' => 'Handover acknowledged successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to acknowledge handover: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to acknowledge handover',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get pending handovers for current staff
     */
    public function pending(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $pendingHandovers = $this->handoverService->getPendingHandoversForStaff($user->id);

            return response()->json([
                'success' => true,
                'data' => $pendingHandovers,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch pending handovers: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch pending handovers',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get handover statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $businessId = $user->businesses()->first()?->id;

            if (!$businessId) {
                return response()->json([
                    'success' => false,
                    'message' => 'No business associated with user',
                ], 400);
            }

            $stats = $this->handoverService->getHandoverStatistics(
                $businessId,
                $request->get('date_from'),
                $request->get('date_to')
            );

            return response()->json([
                'success' => true,
                'data' => $stats,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch handover statistics: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified handover
     */
    public function destroy(Request $request, Handover $handover): JsonResponse
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('delete', $handover)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete this handover',
                ], 403);
            }

            $handover->delete();

            return response()->json([
                'success' => true,
                'message' => 'Handover deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete handover: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete handover',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
