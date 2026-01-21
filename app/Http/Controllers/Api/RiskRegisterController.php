<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RiskRegister;
use App\Services\RiskRegisterService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class RiskRegisterController extends Controller
{
    protected $riskService;

    public function __construct(RiskRegisterService $riskService)
    {
        $this->riskService = $riskService;
    }

    /**
     * Display a listing of risk registers
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('viewAny', RiskRegister::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view risk registers',
                ], 403);
            }

            $businessId = $user->businesses()->first()?->id;

            $query = RiskRegister::with(['resident', 'creator', 'reviewer']);

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->where('business_id', $businessId);
            }

            // Staff can only see risks for assigned residents
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor') && !in_array($user->role, ['nurse', 'doctor'])) {
                $query->whereHas('resident', function ($r) use ($user) {
                    $r->whereHas('assignedUsers', function ($au) use ($user) {
                        $au->where('users.id', $user->id);
                    });
                });
            }

            // Filters
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            if ($request->has('risk_type')) {
                $query->where('risk_type', $request->risk_type);
            }

            if ($request->has('severity')) {
                $query->where('severity', $request->severity);
            }

            if ($request->has('active')) {
                $query->where('active', filter_var($request->active, FILTER_VALIDATE_BOOLEAN));
            }

            if ($request->has('needs_review') && filter_var($request->needs_review, FILTER_VALIDATE_BOOLEAN)) {
                $query->where('active', true)
                     ->where(function ($q) {
                         $q->whereNull('review_date')
                           ->orWhere('review_date', '<=', now());
                     });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'severity');
            $sortOrder = $request->get('sort_order', 'desc');
            
            if ($sortBy === 'severity') {
                // Custom severity sorting: critical > high > medium > low
                $query->orderByRaw("FIELD(severity, 'critical', 'high', 'medium', 'low')");
            } else {
                $query->orderBy($sortBy, $sortOrder);
            }

            $perPage = $request->get('per_page', 15);
            $risks = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $risks,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch risk registers: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch risk registers',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created risk register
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
            if (!$user->can('create', RiskRegister::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to create risk registers',
                ], 403);
            }

            // Validate request
            $validated = $request->validate([
                'resident_id' => 'required|exists:residents,id',
                'risk_type' => 'required|in:fall_risk,allergy_risk,behavioral_risk,medication_sensitivity,infection_risk,mobility_risk,cognitive_risk,nutritional_risk,pressure_ulcer_risk,wandering_risk,choking_risk,other',
                'severity' => 'required|in:low,medium,high,critical',
                'title' => 'required|string|max:255',
                'description' => 'required|string',
                'mitigation_plan' => 'nullable|string',
                'triggers' => 'nullable|string',
                'interventions' => 'nullable|string',
                'identified_date' => 'nullable|date',
                'review_date' => 'nullable|date',
            ]);

            $businessId = $user->businesses()->first()?->id;

            $risk = RiskRegister::create([
                ...$validated,
                'created_by' => $user->id,
                'business_id' => $businessId,
                'active' => true,
            ]);

            return response()->json([
                'success' => true,
                'data' => $risk->load(['resident', 'creator']),
                'message' => 'Risk register created successfully',
            ], 201);
        } catch (\Exception $e) {
            Log::error('Failed to create risk register: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create risk register',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified risk register
     */
    public function show(Request $request, RiskRegister $riskRegister): JsonResponse
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('view', $riskRegister)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this risk register',
                ], 403);
            }

            return response()->json([
                'success' => true,
                'data' => $riskRegister->load(['resident', 'creator', 'reviewer']),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch risk register: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch risk register',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified risk register
     */
    public function update(Request $request, RiskRegister $riskRegister): JsonResponse
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('update', $riskRegister)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to update this risk register',
                ], 403);
            }

            // Validate request
            $validated = $request->validate([
                'risk_type' => 'nullable|in:fall_risk,allergy_risk,behavioral_risk,medication_sensitivity,infection_risk,mobility_risk,cognitive_risk,nutritional_risk,pressure_ulcer_risk,wandering_risk,choking_risk,other',
                'severity' => 'nullable|in:low,medium,high,critical',
                'title' => 'nullable|string|max:255',
                'description' => 'nullable|string',
                'mitigation_plan' => 'nullable|string',
                'triggers' => 'nullable|string',
                'interventions' => 'nullable|string',
                'review_date' => 'nullable|date',
            ]);

            $riskRegister->update($validated);

            return response()->json([
                'success' => true,
                'data' => $riskRegister->load(['resident', 'creator', 'reviewer']),
                'message' => 'Risk register updated successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to update risk register: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update risk register',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Review a risk register
     */
    public function review(Request $request, RiskRegister $riskRegister): JsonResponse
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('review', $riskRegister)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to review this risk register',
                ], 403);
            }

            $validated = $request->validate([
                'review_notes' => 'nullable|string',
                'severity' => 'nullable|in:low,medium,high,critical',
            ]);

            $riskRegister->review(
                $user->id,
                $validated['review_notes'] ?? null,
                $validated['severity'] ?? null
            );

            return response()->json([
                'success' => true,
                'data' => $riskRegister->load(['resident', 'creator', 'reviewer']),
                'message' => 'Risk register reviewed successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to review risk register: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to review risk register',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Resolve a risk register
     */
    public function resolve(Request $request, RiskRegister $riskRegister): JsonResponse
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('resolve', $riskRegister)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to resolve this risk register',
                ], 403);
            }

            $riskRegister->resolve();

            return response()->json([
                'success' => true,
                'data' => $riskRegister->load(['resident', 'creator', 'reviewer']),
                'message' => 'Risk register resolved successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to resolve risk register: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to resolve risk register',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get risk suggestions for a resident
     */
    public function suggestions(Request $request): JsonResponse
    {
        try {
            $residentId = $request->get('resident_id');

            if (!$residentId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Resident ID is required',
                ], 400);
            }

            $suggestions = $this->riskService->suggestRisks($residentId);

            return response()->json([
                'success' => true,
                'data' => $suggestions,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to generate risk suggestions: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate suggestions',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get risk statistics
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

            $stats = $this->riskService->getRiskStatistics($businessId);

            return response()->json([
                'success' => true,
                'data' => $stats,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch risk statistics: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified risk register
     */
    public function destroy(Request $request, RiskRegister $riskRegister): JsonResponse
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('delete', $riskRegister)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete this risk register',
                ], 403);
            }

            $riskRegister->delete();

            return response()->json([
                'success' => true,
                'message' => 'Risk register deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete risk register: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete risk register',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
