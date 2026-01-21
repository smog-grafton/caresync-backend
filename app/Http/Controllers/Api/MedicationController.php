<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Medication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class MedicationController extends Controller
{
    public function __construct()
    {
        // Authorization is handled manually in each method using MedicationPolicy
    }

    /**
     * Display a listing of medications.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('viewAny', Medication::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view medications',
                ], 403);
            }

            $query = Medication::query();

            // Filter by active status
            if ($request->has('is_active')) {
                $query->where('is_active', $request->is_active === '1' || $request->is_active === true);
            } else {
                // Default to active only
                $query->where('is_active', true);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('generic_name', 'like', "%{$search}%");
                });
            }

            // Filter by form
            if ($request->has('form')) {
                $query->where('form', $request->form);
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'name');
            $sortOrder = $request->get('sort_order', 'asc');
            $query->orderBy($sortBy, $sortOrder);

            $perPage = $request->get('per_page', 15);
            $medications = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $medications,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch medications: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch medications',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created medication.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('create', Medication::class)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to create medications',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'generic_name' => 'nullable|string|max:255',
            'form' => 'required|in:tablet,capsule,syrup,injection,cream,drops,inhaler,patch,suppository,other',
            'strength' => 'nullable|string|max:100',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $medication = Medication::create([
                'name' => $request->name,
                'generic_name' => $request->generic_name,
                'form' => $request->form,
                'strength' => $request->strength,
                'description' => $request->description,
                'is_active' => $request->is_active ?? true,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Medication created successfully',
                'data' => $medication,
            ], 201);
        } catch (\Exception $e) {
            Log::error('Failed to create medication: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create medication',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified medication.
     */
    public function show(Request $request, Medication $medication)
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('view', $medication)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this medication',
                ], 403);
            }

            $medication->load('prescriptions');

            return response()->json([
                'success' => true,
                'data' => $medication,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch medication: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch medication',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified medication.
     */
    public function update(Request $request, Medication $medication)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('update', $medication)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update this medication',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255',
            'generic_name' => 'nullable|string|max:255',
            'form' => 'sometimes|in:tablet,capsule,syrup,injection,cream,drops,inhaler,patch,suppository,other',
            'strength' => 'nullable|string|max:100',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $medication->update($request->only([
                'name',
                'generic_name',
                'form',
                'strength',
                'description',
                'is_active',
            ]));

            return response()->json([
                'success' => true,
                'message' => 'Medication updated successfully',
                'data' => $medication,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to update medication: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update medication',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified medication.
     */
    public function destroy(Request $request, Medication $medication)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('delete', $medication)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to delete this medication',
            ], 403);
        }

        try {
            // Check if medication is in use
            if ($medication->prescriptions()->where('status', 'active')->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete medication with active prescriptions',
                ], 422);
            }

            $medication->delete(); // Soft delete

            return response()->json([
                'success' => true,
                'message' => 'Medication deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete medication: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete medication',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
