<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CareNote;
use App\Models\Resident;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CareNoteController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('viewAny', CareNote::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view care notes',
                ], 403);
            }

            $businessId = $user->businesses()->first()?->id;

            $query = CareNote::with(['resident', 'visit', 'staff']);

            // Filter by resident
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            // Filter by visit
            if ($request->has('visit_id')) {
                $query->where('visit_id', $request->visit_id);
            }

            // Filter by mood
            if ($request->has('mood')) {
                $query->where('mood', $request->mood);
            }

            // Filter by date range
            if ($request->has('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->has('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            // Staff access rules:
            // - Admin/supervisor/nurse/doctor see all within their business
            // - Other staff see their own notes and notes for residents they are assigned to
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->whereHas('resident', function ($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });
            }

            if (
                !$user->isFacilityAdmin()
                && !$user->hasRole('supervisor')
                && !$user->hasRole('nurse')
                && !$user->hasRole('doctor')
            ) {
                $query->where(function ($q) use ($user) {
                    $q->where('staff_id', $user->id)
                        ->orWhereHas('resident.assignedUsers', function ($q2) use ($user) {
                            $q2->where('users.id', $user->id);
                        });
                });
            }

            // Sorting
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy('created_at', $sortOrder);

            $perPage = $request->get('per_page', 15);
            $notes = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $notes,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch care notes: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch care notes',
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

        // Check authorization
        if (!$user->can('create', CareNote::class)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to create care notes',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'resident_id' => 'required|exists:residents,id',
            'visit_id' => 'nullable|exists:visits,id',
            'mood' => 'required|in:stable,improved,declined,critical',
            'condition_summary' => 'required|string',
            'tasks_completed' => 'nullable|array',
            'observations' => 'nullable|string',
            'risks_noted' => 'nullable|string',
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

            // Check resident access and tenancy
            $resident = Resident::with('assignedUsers')->findOrFail($request->resident_id);
            $businessId = $user->businesses()->first()?->id;

            if (!$user->isFacilityAdmin() && $resident->business_id != $businessId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to create care note for this resident',
                ], 403);
            }

            // Ensure staff is actually assigned to resident unless they are admin/supervisor/nurse/doctor
            if (
                !$user->isFacilityAdmin()
                && !$user->hasRole('supervisor')
                && !$user->hasRole('nurse')
                && !$user->hasRole('doctor')
            ) {
                $isAssigned = $resident->assignedUsers()->where('users.id', $user->id)->exists();
                if (!$isAssigned) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You are not assigned to this resident',
                    ], 403);
                }
            }

            // Optional: validate visit belongs to same resident
            if ($request->visit_id) {
                $visit = Visit::findOrFail($request->visit_id);
                if ($visit->resident_id !== $resident->id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Visit does not belong to this resident',
                    ], 422);
                }
            }

            $careNote = CareNote::create([
                'resident_id' => $resident->id,
                'visit_id' => $request->visit_id,
                'staff_id' => $user->id,
                'mood' => $request->mood,
                'condition_summary' => $request->condition_summary,
                'tasks_completed' => $request->tasks_completed,
                'observations' => $request->observations,
                'risks_noted' => $request->risks_noted,
                'metadata' => $request->metadata,
            ]);

            DB::commit();

            $careNote->load(['resident', 'visit', 'staff']);

            return response()->json([
                'success' => true,
                'message' => 'Care note created successfully',
                'data' => $careNote,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create care note: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to create care note',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, CareNote $careNote)
    {
        try {
            if (!$request->user()->can('view', $careNote)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this care note',
                ], 403);
            }

            $careNote->load(['resident', 'visit', 'staff']);

            return response()->json([
                'success' => true,
                'data' => $careNote,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch care note: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch care note',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, CareNote $careNote)
    {
        $user = $request->user();

        if (!$user->can('update', $careNote)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update this care note',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'mood' => 'sometimes|in:stable,improved,declined,critical',
            'condition_summary' => 'sometimes|required|string',
            'tasks_completed' => 'nullable|array',
            'observations' => 'nullable|string',
            'risks_noted' => 'nullable|string',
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

            $careNote->update($request->only([
                'mood',
                'condition_summary',
                'tasks_completed',
                'observations',
                'risks_noted',
                'metadata',
            ]));

            DB::commit();

            $careNote->load(['resident', 'visit', 'staff']);

            return response()->json([
                'success' => true,
                'message' => 'Care note updated successfully',
                'data' => $careNote,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update care note: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to update care note',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, CareNote $careNote)
    {
        try {
            if (!$request->user()->can('delete', $careNote)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete this care note',
                ], 403);
            }

            $careNote->delete();

            return response()->json([
                'success' => true,
                'message' => 'Care note deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete care note: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete care note',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
