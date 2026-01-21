<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Prescription;
use App\Models\Resident;
use App\Models\Medication;
use App\Models\MedicationSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PrescriptionController extends Controller
{
    public function __construct()
    {
        // Authorization is handled manually in each method using PrescriptionPolicy
    }

    /**
     * Display a listing of prescriptions.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('viewAny', Prescription::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view prescriptions',
                ], 403);
            }

            $businessId = $user->businesses()->first()?->id;

            $query = Prescription::with([
                'resident', 
                'medication', 
                'carePlan', 
                'prescriber'
            ]);

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->whereHas('resident', function($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });
            }

            // Staff can only see prescriptions for assigned residents
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                $assignedResidents = $user->assignedResidents()->pluck('residents.id')->toArray();
                if (empty($assignedResidents)) {
                    return response()->json([
                        'success' => true,
                        'data' => ['data' => [], 'total' => 0],
                    ]);
                }
                $query->whereIn('resident_id', $assignedResidents);
            }

            // Filter by resident
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            // Filter by status
            if ($request->has('status') && $request->status !== '') {
                $query->where('status', $request->status);
            }
            // Note: Removed default filter to show all prescriptions when no status filter is provided

            // Filter by medication
            if ($request->has('medication_id')) {
                $query->where('medication_id', $request->medication_id);
            }

            // Filter by PRN
            if ($request->has('is_prn')) {
                $query->where('is_prn', $request->is_prn === '1' || $request->is_prn === true);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->whereHas('medication', function($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                          ->orWhere('generic_name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('resident', function($q) use ($search) {
                        $q->where('full_name', 'like', "%{$search}%");
                    });
                });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'start_date');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            $perPage = $request->get('per_page', 15);
            $prescriptions = $query->paginate($perPage);

            // Load schedules separately to avoid relationship loading issues
            $prescriptions->getCollection()->transform(function ($prescription) {
                $prescription->load(['schedules' => function($q) {
                    $q->where('is_active', true)->whereNull('deleted_at');
                }]);
                return $prescription;
            });

            return response()->json([
                'success' => true,
                'data' => $prescriptions,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch prescriptions: ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch prescriptions',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while fetching prescriptions',
            ], 500);
        }
    }

    /**
     * Store a newly created prescription.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('create', Prescription::class)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to create prescriptions',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'resident_id' => 'required|exists:residents,id',
            'medication_id' => 'required|exists:medications,id',
            'care_plan_id' => 'nullable|exists:care_plans,id',
            'prescribed_by' => 'nullable|string|max:255',
            'prescribed_by_user_id' => 'nullable|exists:users,id',
            'dosage' => 'required|string|max:100',
            'frequency' => 'required|string|max:100',
            'route' => 'required|in:oral,iv,im,topical,inhalation,sublingual,rectal,other',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after:start_date',
            'instructions' => 'nullable|string',
            'warnings' => 'nullable|string',
            'is_prn' => 'nullable|boolean',
            'schedules' => 'nullable|array',
            'schedules.*.scheduled_time' => 'required|date_format:H:i',
            'schedules.*.days_of_week' => 'nullable|array',
            'schedules.*.days_of_week.*' => 'in:Monday,Tuesday,Wednesday,Thursday,Friday,Saturday,Sunday',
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
                    'message' => 'Unauthorized to create prescription for this resident',
                ], 403);
            }

            $prescription = Prescription::create([
                'resident_id' => $request->resident_id,
                'medication_id' => $request->medication_id,
                'care_plan_id' => $request->care_plan_id,
                'prescribed_by' => $request->prescribed_by,
                'prescribed_by_user_id' => $request->prescribed_by_user_id,
                'dosage' => $request->dosage,
                'frequency' => $request->frequency,
                'route' => $request->route,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'instructions' => $request->instructions,
                'warnings' => $request->warnings,
                'is_prn' => $request->is_prn ?? false,
                'status' => 'active',
                'created_by' => $user->id,
            ]);

            // Create schedules if provided
            if ($request->has('schedules') && is_array($request->schedules)) {
                foreach ($request->schedules as $scheduleData) {
                    MedicationSchedule::create([
                        'prescription_id' => $prescription->id,
                        'scheduled_time' => $scheduleData['scheduled_time'],
                        'days_of_week' => $scheduleData['days_of_week'] ?? null,
                        'is_active' => true,
                    ]);
                }
            }

            DB::commit();

            $prescription->load(['resident', 'medication', 'carePlan', 'prescriber', 'schedules']);

            return response()->json([
                'success' => true,
                'message' => 'Prescription created successfully',
                'data' => $prescription,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create prescription: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create prescription',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified prescription.
     */
    public function show(Request $request, Prescription $prescription)
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('view', $prescription)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this prescription',
                ], 403);
            }

            $prescription->load([
                'resident',
                'medication',
                'carePlan',
                'prescriber',
                'creator',
                'schedules',
                'administrations' => function($q) {
                    $q->orderBy('scheduled_time', 'desc')->limit(50);
                }
            ]);

            return response()->json([
                'success' => true,
                'data' => $prescription,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch prescription: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch prescription',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified prescription.
     */
    public function update(Request $request, Prescription $prescription)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('update', $prescription)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update this prescription',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'dosage' => 'sometimes|string|max:100',
            'frequency' => 'sometimes|string|max:100',
            'route' => 'sometimes|in:oral,iv,im,topical,inhalation,sublingual,rectal,other',
            'start_date' => 'sometimes|date',
            'end_date' => 'nullable|date|after:start_date',
            'instructions' => 'nullable|string',
            'warnings' => 'nullable|string',
            'is_prn' => 'nullable|boolean',
            'status' => 'sometimes|in:active,paused,completed,cancelled',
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

            $updateData = $request->only([
                'dosage',
                'frequency',
                'route',
                'start_date',
                'end_date',
                'instructions',
                'warnings',
                'is_prn',
            ]);

            // Handle status changes
            if ($request->has('status')) {
                $updateData['status'] = $request->status;
                
                if ($request->status === 'paused') {
                    $updateData['paused_at'] = now();
                } elseif ($request->status === 'completed') {
                    $updateData['completed_at'] = now();
                } elseif ($request->status === 'cancelled') {
                    $updateData['cancelled_at'] = now();
                    $updateData['cancellation_reason'] = $request->cancellation_reason;
                }
            }

            $prescription->update($updateData);

            DB::commit();

            $prescription->load(['resident', 'medication', 'carePlan', 'prescriber', 'schedules']);

            return response()->json([
                'success' => true,
                'message' => 'Prescription updated successfully',
                'data' => $prescription,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update prescription: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update prescription',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified prescription.
     */
    public function destroy(Request $request, Prescription $prescription)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('delete', $prescription)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to delete this prescription',
            ], 403);
        }

        try {
            // Prescriptions should be cancelled, not deleted
            // But allow soft delete for admin
            $prescription->delete();

            return response()->json([
                'success' => true,
                'message' => 'Prescription deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete prescription: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete prescription',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Pause a prescription.
     */
    public function pause(Request $request, Prescription $prescription)
    {
        $user = $request->user();

        if (!$user->can('pause', $prescription)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to pause this prescription',
            ], 403);
        }

        try {
            $prescription->update([
                'status' => 'paused',
                'paused_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Prescription paused successfully',
                'data' => $prescription,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to pause prescription: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to pause prescription',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Resume a paused prescription.
     */
    public function resume(Request $request, Prescription $prescription)
    {
        $user = $request->user();

        if (!$user->can('pause', $prescription)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to resume this prescription',
            ], 403);
        }

        try {
            $prescription->update([
                'status' => 'active',
                'paused_at' => null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Prescription resumed successfully',
                'data' => $prescription,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to resume prescription: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to resume prescription',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
