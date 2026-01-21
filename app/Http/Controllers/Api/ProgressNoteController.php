<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProgressNote;
use App\Models\Resident;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProgressNoteController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->can('viewAny', ProgressNote::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view progress notes',
                ], 403);
            }

            $businessId = $user->businesses()->first()?->id;

            $query = ProgressNote::with(['resident', 'author']);

            // Filter by resident
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            // Filter by date range (created_at or period range)
            if ($request->has('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->has('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            // Filter by period
            if ($request->has('period_start')) {
                $query->whereDate('period_start', '>=', $request->period_start);
            }
            if ($request->has('period_end')) {
                $query->whereDate('period_end', '<=', $request->period_end);
            }

            // Tenancy and role-based filtering
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->whereHas('resident', function ($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });
            }

            // Frontline staff: only notes for assigned residents
            if (
                !$user->isFacilityAdmin()
                && !$user->hasRole('supervisor')
                && !$user->hasRole('nurse')
                && !$user->hasRole('doctor')
            ) {
                $query->whereHas('resident.assignedUsers', function ($q) use ($user) {
                    $q->where('users.id', $user->id);
                });
            }

            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy('period_start', $sortOrder);

            $perPage = $request->get('per_page', 15);
            $notes = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $notes,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch progress notes: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch progress notes',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        if (!$user->can('create', ProgressNote::class)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to create progress notes',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'resident_id' => 'required|exists:residents,id',
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'summary' => 'required|string',
            'medication_effectiveness' => 'nullable|string',
            'care_plan_changes' => 'nullable|string',
            'recommendations' => 'nullable|string',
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

            $resident = Resident::findOrFail($request->resident_id);
            $businessId = $user->businesses()->first()?->id;

            if (!$user->isFacilityAdmin() && $resident->business_id != $businessId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to create progress note for this resident',
                ], 403);
            }

            $progressNote = ProgressNote::create([
                'resident_id' => $resident->id,
                'author_id' => $user->id,
                'period_start' => $request->period_start,
                'period_end' => $request->period_end,
                'summary' => $request->summary,
                'medication_effectiveness' => $request->medication_effectiveness,
                'care_plan_changes' => $request->care_plan_changes,
                'recommendations' => $request->recommendations,
                'metadata' => $request->metadata,
            ]);

            DB::commit();

            $progressNote->load(['resident', 'author']);

            return response()->json([
                'success' => true,
                'message' => 'Progress note created successfully',
                'data' => $progressNote,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create progress note: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to create progress note',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, ProgressNote $progressNote)
    {
        try {
            if (!$request->user()->can('view', $progressNote)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this progress note',
                ], 403);
            }

            $progressNote->load(['resident', 'author']);

            return response()->json([
                'success' => true,
                'data' => $progressNote,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch progress note: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch progress note',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ProgressNote $progressNote)
    {
        $user = $request->user();

        if (!$user->can('update', $progressNote)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update this progress note',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'period_start' => 'sometimes|date',
            'period_end' => 'sometimes|date|after_or_equal:period_start',
            'summary' => 'sometimes|required|string',
            'medication_effectiveness' => 'nullable|string',
            'care_plan_changes' => 'nullable|string',
            'recommendations' => 'nullable|string',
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

            $progressNote->update($request->only([
                'period_start',
                'period_end',
                'summary',
                'medication_effectiveness',
                'care_plan_changes',
                'recommendations',
                'metadata',
            ]));

            DB::commit();

            $progressNote->load(['resident', 'author']);

            return response()->json([
                'success' => true,
                'message' => 'Progress note updated successfully',
                'data' => $progressNote,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update progress note: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to update progress note',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, ProgressNote $progressNote)
    {
        try {
            if (!$request->user()->can('delete', $progressNote)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete this progress note',
                ], 403);
            }

            $progressNote->delete();

            return response()->json([
                'success' => true,
                'message' => 'Progress note deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete progress note: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete progress note',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
