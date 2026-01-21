<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CarePlanTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class CarePlanTemplateController extends Controller
{
    /**
     * Display a listing of care plan templates.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            $businessId = $user->businesses()->first()?->id;

            $query = CarePlanTemplate::query();

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->where(function($q) use ($businessId) {
                    $q->where('business_id', $businessId)
                      ->orWhere('is_system', true); // Include system templates
                });
            } elseif (!$user->isFacilityAdmin()) {
                // Non-admin without business can only see system templates
                $query->where('is_system', true);
            }

            // Filter by active status
            if ($request->has('is_active')) {
                $query->where('is_active', $request->is_active);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $templates = $query->with(['creator', 'business'])
                ->orderBy('is_system', 'desc')
                ->orderBy('name')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'data' => $templates,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch care plan templates',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created care plan template.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Only facility admin can create templates
        if (!$user->isFacilityAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only facility admins can create templates.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'fields_schema' => 'nullable|array',
            'default_goals' => 'nullable|array',
            'default_interventions' => 'nullable|array',
            'default_frequency' => 'nullable|array',
            'default_responsible_roles' => 'nullable|array',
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
            $businessId = $user->businesses()->first()?->id;

            $template = CarePlanTemplate::create([
                'business_id' => $businessId,
                'name' => $request->name,
                'description' => $request->description,
                'fields_schema' => $request->fields_schema,
                'default_goals' => $request->default_goals,
                'default_interventions' => $request->default_interventions,
                'default_frequency' => $request->default_frequency,
                'default_responsible_roles' => $request->default_responsible_roles,
                'created_by' => $user->id,
                'is_active' => $request->is_active ?? true,
                'is_system' => false,
            ]);

            $template->load(['creator', 'business']);

            return response()->json([
                'success' => true,
                'message' => 'Care plan template created successfully',
                'data' => $template,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create care plan template',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified care plan template.
     */
    public function show(Request $request, string $id)
    {
        try {
            $user = $request->user();
            $template = CarePlanTemplate::with(['creator', 'business'])->findOrFail($id);

            // Check access
            $businessId = $user->businesses()->first()?->id;
            if (!$user->isFacilityAdmin()) {
                if (!$template->is_system && $template->business_id != $businessId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized to view this template',
                    ], 403);
                }
            }

            return response()->json([
                'success' => true,
                'data' => $template,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch care plan template',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified care plan template.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        $template = CarePlanTemplate::findOrFail($id);

        // Only facility admin can update templates
        if (!$user->isFacilityAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only facility admins can update templates.',
            ], 403);
        }

        // Cannot update system templates
        if ($template->is_system) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot update system templates.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'fields_schema' => 'nullable|array',
            'default_goals' => 'nullable|array',
            'default_interventions' => 'nullable|array',
            'default_frequency' => 'nullable|array',
            'default_responsible_roles' => 'nullable|array',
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
            $template->update($request->only([
                'name', 'description', 'fields_schema', 'default_goals',
                'default_interventions', 'default_frequency', 'default_responsible_roles', 'is_active'
            ]));

            $template->load(['creator', 'business']);

            return response()->json([
                'success' => true,
                'message' => 'Care plan template updated successfully',
                'data' => $template,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update care plan template',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified care plan template.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        $template = CarePlanTemplate::findOrFail($id);

        // Only facility admin can delete templates
        if (!$user->isFacilityAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only facility admins can delete templates.',
            ], 403);
        }

        // Cannot delete system templates
        if ($template->is_system) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete system templates.',
            ], 403);
        }

        try {
            $template->delete();

            return response()->json([
                'success' => true,
                'message' => 'Care plan template deleted successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete care plan template',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
