<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CarePlan;
use App\Models\CarePlanReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class CarePlanReviewController extends Controller
{
    /**
     * Display a listing of reviews for a care plan.
     */
    public function index(Request $request, string $carePlanId)
    {
        try {
            $user = $request->user();
            $carePlan = CarePlan::findOrFail($carePlanId);

            // Check access
            $businessId = $user->businesses()->first()?->id;
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                $assignedResidentIds = $user->assignedResidents()->pluck('residents.id');
                if (!in_array($carePlan->resident_id, $assignedResidentIds->toArray())) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to view reviews for this care plan',
                    ], 403);
                }
            }

            $reviews = CarePlanReview::where('care_plan_id', $carePlanId)
                ->with('reviewer')
                ->orderBy('review_date', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $reviews,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch care plan reviews',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created care plan review.
     */
    public function store(Request $request, string $carePlanId)
    {
        $user = $request->user();
        $carePlan = CarePlan::findOrFail($carePlanId);

        // Only facility admin, supervisor, and assigned staff can create reviews
        if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
            $assignedResidentIds = $user->assignedResidents()->pluck('residents.id');
            if (!in_array($carePlan->resident_id, $assignedResidentIds->toArray())) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to create review for this care plan',
                ], 403);
            }
        }

        $validator = Validator::make($request->all(), [
            'review_notes' => 'nullable|string',
            'review_date' => 'required|date',
            'outcome' => 'nullable|array',
            'next_review_date' => 'nullable|date|after:review_date',
            'status' => 'nullable|in:scheduled,in_progress,completed,cancelled',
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

            $review = CarePlanReview::create([
                'care_plan_id' => $carePlanId,
                'reviewed_by' => $user->id,
                'review_notes' => $request->review_notes,
                'review_date' => $request->review_date,
                'outcome' => $request->outcome,
                'next_review_date' => $request->next_review_date,
                'status' => $request->status ?? 'completed',
            ]);

            // Update care plan's next review date if provided
            if ($request->next_review_date) {
                $carePlan->update([
                    'next_review_date' => $request->next_review_date,
                ]);
            }

            DB::commit();

            $review->load('reviewer');

            return response()->json([
                'success' => true,
                'message' => 'Care plan review created successfully',
                'data' => $review,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create care plan review',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified care plan review.
     */
    public function show(Request $request, string $carePlanId, string $reviewId)
    {
        try {
            $user = $request->user();
            $review = CarePlanReview::with(['carePlan.resident', 'reviewer'])
                ->where('care_plan_id', $carePlanId)
                ->findOrFail($reviewId);

            // Check access
            $carePlan = $review->carePlan;
            $businessId = $user->businesses()->first()?->id;
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                $assignedResidentIds = $user->assignedResidents()->pluck('residents.id');
                if (!in_array($carePlan->resident_id, $assignedResidentIds->toArray())) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to view this review',
                    ], 403);
                }
            }

            return response()->json([
                'success' => true,
                'data' => $review,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch care plan review',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
