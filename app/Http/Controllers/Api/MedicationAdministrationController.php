<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MedicationAdministration;
use App\Models\MedicationSchedule;
use App\Models\Prescription;
use App\Models\Resident;
use App\Models\Task;
use App\Models\Incident;
use App\Models\MedicationEvidence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class MedicationAdministrationController extends Controller
{
    public function __construct()
    {
        // Authorization is handled manually in each method using MedicationAdministrationPolicy
    }

    /**
     * Display a listing of medication administrations.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('viewAny', MedicationAdministration::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view administrations',
                ], 403);
            }

            $businessId = $user->businesses()->first()?->id;

            $query = MedicationAdministration::with([
                'resident',
                'prescription.medication',
                'medicationSchedule',
                'visit',
                'task',
                'administeredByUser',
                'incident'
            ]);

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $query->whereHas('resident', function($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });
            }

            // Staff can only see administrations for assigned residents or their own
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                $assignedResidents = $user->assignedResidents()->pluck('residents.id')->toArray();
                $query->where(function($q) use ($assignedResidents, $user) {
                    $q->whereIn('resident_id', $assignedResidents)
                      ->orWhere('administered_by', $user->id);
                });
            }

            // Filter by resident
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            // Filter by visit
            if ($request->has('visit_id')) {
                $query->where('visit_id', $request->visit_id);
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by date range
            if ($request->has('date_from')) {
                $query->whereDate('scheduled_time', '>=', $request->date_from);
            }
            if ($request->has('date_to')) {
                $query->whereDate('scheduled_time', '<=', $request->date_to);
            }

            // Filter by requires incident
            if ($request->has('requires_incident')) {
                $query->where('requires_incident', $request->requires_incident === '1' || $request->requires_incident === true);
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'scheduled_time');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            $perPage = $request->get('per_page', 15);
            $administrations = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $administrations,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch administrations: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch administrations',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created medication administration (MAR record).
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('create', MedicationAdministration::class)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to create administrations',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'medication_schedule_id' => 'required|exists:medication_schedules,id',
            'prescription_id' => 'required|exists:prescriptions,id',
            'resident_id' => 'required|exists:residents,id',
            'visit_id' => 'nullable|exists:visits,id',
            'task_id' => 'nullable|exists:tasks,id',
            'scheduled_time' => 'required|date',
            'administered_at' => 'nullable|date',
            'dosage_given' => 'nullable|string|max:100',
            'status' => 'required|in:given,missed,refused,delayed,error,partial',
            'refusal_reason' => 'nullable|in:patient_refused,not_available,contraindicated,other',
            'reason_for_variance' => 'nullable|string',
            'clinical_notes' => 'nullable|string',
            'evidence' => 'nullable|array',
            'create_incident' => 'nullable|boolean', // Whether to auto-create incident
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

            // Verify schedule and prescription match
            $schedule = MedicationSchedule::findOrFail($request->medication_schedule_id);
            $prescription = Prescription::findOrFail($request->prescription_id);
            
            if ($schedule->prescription_id !== $prescription->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Schedule and prescription do not match',
                ], 422);
            }

            // Check for duplicate administration (prevent double-dosing)
            $existing = MedicationAdministration::where('medication_schedule_id', $request->medication_schedule_id)
                ->where('scheduled_time', $request->scheduled_time)
                ->where('status', 'given')
                ->whereNull('deleted_at')
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => false,
                    'message' => 'This medication has already been administered at this scheduled time',
                ], 422);
            }

            // Calculate latency
            $scheduledTime = new \DateTime($request->scheduled_time);
            $administeredTime = $request->administered_at ? new \DateTime($request->administered_at) : now();
            $diffMinutes = $administeredTime->diff($scheduledTime)->i;
            $isLate = $diffMinutes > 15;
            $isEarly = $diffMinutes < -15 && abs($diffMinutes) > 15;

            // Determine if incident is required
            $requiresIncident = in_array($request->status, ['missed', 'refused', 'error']) 
                || ($request->status === 'delayed' && $isLate);

            $administration = MedicationAdministration::create([
                'medication_schedule_id' => $request->medication_schedule_id,
                'prescription_id' => $request->prescription_id,
                'resident_id' => $request->resident_id,
                'visit_id' => $request->visit_id,
                'task_id' => $request->task_id,
                'administered_by' => $user->id,
                'scheduled_time' => $request->scheduled_time,
                'administered_at' => $request->administered_at ?? now(),
                'dosage_given' => $request->dosage_given ?? $prescription->dosage,
                'status' => $request->status,
                'refusal_reason' => $request->refusal_reason,
                'reason_for_variance' => $request->reason_for_variance,
                'clinical_notes' => $request->clinical_notes,
                'evidence' => $request->evidence,
                'is_late' => $isLate,
                'minutes_late' => $isLate ? $diffMinutes : null,
                'is_early' => $isEarly,
                'requires_incident' => $requiresIncident || ($request->create_incident ?? false),
                'is_immutable' => true, // Lock immediately after creation
            ]);

            // Update task if linked
            if ($request->task_id) {
                $task = Task::find($request->task_id);
                if ($task && $request->status === 'given') {
                    $task->update([
                        'status' => 'completed',
                        'proof' => array_merge($task->proof ?? [], [
                            'medication_administration_id' => $administration->id,
                            'administered_at' => $administration->administered_at,
                        ]),
                    ]);
                }
            }

            // Create incident if required
            $incident = null;
            if ($administration->requires_incident) {
                $incident = $this->createMedicationIncident($administration, $user);
                $administration->update(['incident_id' => $incident->id]);
            }

            DB::commit();

            $administration->load([
                'resident',
                'prescription.medication',
                'medicationSchedule',
                'visit',
                'task',
                'administeredByUser',
                'incident'
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Medication administration recorded successfully',
                'data' => $administration,
                'incident_created' => $incident !== null,
                'incident' => $incident,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create administration: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create administration',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified administration.
     */
    public function show(Request $request, MedicationAdministration $medicationAdministration)
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('view', $medicationAdministration)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this administration',
                ], 403);
            }

            $medicationAdministration->load([
                'resident',
                'prescription.medication',
                'medicationSchedule',
                'visit',
                'task',
                'administeredByUser',
                'supervisedByUser',
                'incident',
                'evidenceFiles.uploader'
            ]);

            return response()->json([
                'success' => true,
                'data' => $medicationAdministration,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch administration: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch administration',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified administration (only if not immutable or supervisor override).
     */
    public function update(Request $request, MedicationAdministration $medicationAdministration)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('update', $medicationAdministration)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update this administration',
            ], 403);
        }

        // Check if immutable and requires override
        if ($medicationAdministration->is_immutable && !$user->can('override', $medicationAdministration)) {
            return response()->json([
                'success' => false,
                'message' => 'This record is locked and requires supervisor override',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'administered_at' => 'nullable|date',
            'dosage_given' => 'nullable|string|max:100',
            'status' => 'sometimes|in:given,missed,refused,delayed,error,partial',
            'refusal_reason' => 'nullable|in:patient_refused,not_available,contraindicated,other',
            'reason_for_variance' => 'nullable|string',
            'clinical_notes' => 'nullable|string',
            'evidence' => 'nullable|array',
            'override_reason' => 'nullable|string|required_if:is_immutable,true',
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
                'administered_at',
                'dosage_given',
                'status',
                'refusal_reason',
                'reason_for_variance',
                'clinical_notes',
                'evidence',
            ]);

            // If overriding immutable record
            if ($medicationAdministration->is_immutable && $user->can('override', $medicationAdministration)) {
                $updateData['supervised_by'] = $user->id;
                $updateData['override_reason'] = $request->override_reason;
            }

            // Recalculate latency if time changed
            if ($request->has('administered_at')) {
                $scheduledTime = $medicationAdministration->scheduled_time;
                $administeredTime = new \DateTime($request->administered_at);
                $diffMinutes = $administeredTime->diff($scheduledTime)->i;
                $updateData['is_late'] = $diffMinutes > 15;
                $updateData['minutes_late'] = $diffMinutes > 15 ? $diffMinutes : null;
                $updateData['is_early'] = $diffMinutes < -15 && abs($diffMinutes) > 15;
            }

            $medicationAdministration->update($updateData);

            DB::commit();

            $medicationAdministration->load([
                'resident',
                'prescription.medication',
                'medicationSchedule',
                'visit',
                'task',
                'administeredByUser',
                'supervisedByUser',
                'incident'
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Administration updated successfully',
                'data' => $medicationAdministration,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update administration: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update administration',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified administration (soft delete, admin only).
     */
    public function destroy(Request $request, MedicationAdministration $medicationAdministration)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('delete', $medicationAdministration)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to delete this administration',
            ], 403);
        }

        try {
            // Soft delete only
            $medicationAdministration->delete();

            return response()->json([
                'success' => true,
                'message' => 'Administration deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete administration: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete administration',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Upload evidence for an administration.
     */
    public function uploadEvidence(Request $request, MedicationAdministration $medicationAdministration)
    {
        $user = $request->user();

        // Check authorization
        if (!$user->can('view', $medicationAdministration)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to upload evidence',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'file' => 'required|file|mimes:jpeg,jpg,png,pdf|max:10240', // 10MB max
            'evidence_type' => 'nullable|in:photo,document,signature,other',
            'notes' => 'nullable|string',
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
            $path = $file->store('medications/evidence', 'public');

            $evidence = MedicationEvidence::create([
                'medication_administration_id' => $medicationAdministration->id,
                'file_path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'file_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
                'evidence_type' => $request->evidence_type ?? 'photo',
                'notes' => $request->notes,
                'uploaded_by' => $user->id,
            ]);

            // Update administration evidence array
            $currentEvidence = $medicationAdministration->evidence ?? [];
            $currentEvidence['files'][] = [
                'id' => $evidence->id,
                'file_path' => Storage::url($path),
                'file_name' => $evidence->file_name,
                'evidence_type' => $evidence->evidence_type,
                'uploaded_at' => $evidence->created_at,
            ];
            $medicationAdministration->update(['evidence' => $currentEvidence]);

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
     * Get scheduled medications for a visit.
     */
    public function getScheduledForVisit(Request $request, $visitId)
    {
        try {
            $user = $request->user();
            $visit = \App\Models\Visit::findOrFail($visitId);

            // Check visit access
            if (!$user->can('view', $visit)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view this visit',
                ], 403);
            }

            // Get scheduled medications for the visit time window
            $visitDate = $visit->visit_date;
            $visitStartTime = $visit->start_time; // Time string (HH:mm:ss)
            $visitEndTime = $visit->end_time ?? $visit->start_time; // Time string (HH:mm:ss)

            // Get active prescriptions for resident
            $prescriptions = Prescription::where('resident_id', $visit->resident_id)
                ->where('status', 'active')
                ->where('start_date', '<=', $visitDate)
                ->where(function($q) use ($visitDate) {
                    $q->whereNull('end_date')
                      ->orWhere('end_date', '>=', $visitDate);
                })
                ->with(['medication', 'activeSchedules'])
                ->get();

            $scheduledMeds = [];
            foreach ($prescriptions as $prescription) {
                foreach ($prescription->activeSchedules as $schedule) {
                    $scheduledTime = $schedule->scheduled_time; // Time string (HH:mm:ss)
                    
                    // Check if scheduled time falls within visit window (compare time strings)
                    if ($scheduledTime >= $visitStartTime && $scheduledTime <= $visitEndTime) {
                        // Create full datetime for scheduled time
                        $scheduledDateTime = \Carbon\Carbon::parse($visitDate->format('Y-m-d') . ' ' . $scheduledTime);
                        
                        // Check if already administered
                        $administered = MedicationAdministration::where('medication_schedule_id', $schedule->id)
                            ->whereDate('scheduled_time', $visitDate)
                            ->whereTime('scheduled_time', $scheduledTime)
                            ->where('status', 'given')
                            ->whereNull('deleted_at')
                            ->exists();

                        $scheduledMeds[] = [
                            'schedule' => $schedule,
                            'prescription' => $prescription,
                            'medication' => $prescription->medication,
                            'scheduled_time' => $scheduledDateTime->toISOString(),
                            'already_administered' => $administered,
                        ];
                    }
                }
            }

            return response()->json([
                'success' => true,
                'data' => $scheduledMeds,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch scheduled medications: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch scheduled medications',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get scheduled medications for today (based on schedules, not administrations)
     */
    public function getScheduledForToday(Request $request)
    {
        try {
            $user = $request->user();

            // Check authorization
            if (!$user->can('viewAny', MedicationAdministration::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view scheduled medications',
                ], 403);
            }

            $businessId = $user->businesses()->first()?->id;
            $today = \Carbon\Carbon::today();
            $dayName = $today->format('l'); // Monday, Tuesday, etc.

            // Get active prescriptions
            $prescriptionsQuery = Prescription::where('status', 'active')
                ->whereDate('start_date', '<=', $today)
                ->where(function($q) use ($today) {
                    $q->whereNull('end_date')
                      ->orWhereDate('end_date', '>=', $today);
                })
                ->with(['medication', 'resident']);

            // Filter by business if not facility admin
            if (!$user->isFacilityAdmin() && $businessId) {
                $prescriptionsQuery->whereHas('resident', function($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });
            }

            // Staff can only see scheduled medications for assigned residents
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                $assignedResidents = $user->assignedResidents()->pluck('residents.id')->toArray();
                if (empty($assignedResidents)) {
                    return response()->json([
                        'success' => true,
                        'data' => [],
                    ]);
                }
                $prescriptionsQuery->whereIn('resident_id', $assignedResidents);
            }

            $prescriptions = $prescriptionsQuery->get();

            $scheduledMeds = [];
            foreach ($prescriptions as $prescription) {
                // Load active schedules - use the relationship properly
                $schedules = MedicationSchedule::where('prescription_id', $prescription->id)
                    ->where('is_active', true)
                    ->get();
                
                foreach ($schedules as $schedule) {
                    // Check if schedule applies to today
                    if (!$schedule->appliesToDay($dayName)) {
                        continue;
                    }

                    // Create full datetime for scheduled time today
                    $scheduledDateTime = \Carbon\Carbon::parse($today->format('Y-m-d') . ' ' . $schedule->scheduled_time);
                    
                    // Check if already administered
                    $existingAdmin = MedicationAdministration::where('medication_schedule_id', $schedule->id)
                        ->whereDate('scheduled_time', $today)
                        ->whereTime('scheduled_time', $schedule->scheduled_time)
                        ->whereNull('deleted_at')
                        ->first();

                    // Determine status
                    $status = 'scheduled'; // Default status
                    $administeredAt = null;
                    if ($existingAdmin) {
                        $status = $existingAdmin->status;
                        $administeredAt = $existingAdmin->administered_at;
                    } else {
                        // Check if overdue (scheduled time has passed)
                        if ($scheduledDateTime->isPast()) {
                            $status = 'overdue';
                        }
                    }

                    $scheduledMeds[] = [
                        'id' => $schedule->id . '_' . $today->format('Y-m-d'), // Unique ID for this scheduled dose
                        'medication_schedule_id' => $schedule->id,
                        'prescription_id' => $prescription->id,
                        'resident_id' => $prescription->resident_id,
                        'medication' => $prescription->medication,
                        'prescription' => [
                            'id' => $prescription->id,
                            'dosage' => $prescription->dosage,
                            'route' => $prescription->route,
                            'instructions' => $prescription->instructions,
                        ],
                        'resident' => $prescription->resident,
                        'scheduled_time' => $scheduledDateTime->toISOString(),
                        'status' => $status,
                        'administered_at' => $administeredAt,
                        'administration_id' => $existingAdmin ? $existingAdmin->id : null,
                    ];
                }
            }

            // Sort by scheduled time
            usort($scheduledMeds, function($a, $b) {
                return strtotime($a['scheduled_time']) - strtotime($b['scheduled_time']);
            });

            return response()->json([
                'success' => true,
                'data' => $scheduledMeds,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to get scheduled medications for today: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to get scheduled medications',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create incident for medication administration failure.
     */
    private function createMedicationIncident(MedicationAdministration $administration, $user)
    {
        $typeMap = [
            'missed' => 'medication_error',
            'refused' => 'medication_error',
            'error' => 'medication_error',
            'delayed' => 'medication_error',
        ];

        $severityMap = [
            'missed' => 'high',
            'refused' => 'medium',
            'error' => 'high',
            'delayed' => 'low',
        ];

        $incident = Incident::create([
            'resident_id' => $administration->resident_id,
            'visit_id' => $administration->visit_id,
            'reported_by_user_id' => $user->id,
            'type' => $typeMap[$administration->status] ?? 'medication_error',
            'severity' => $severityMap[$administration->status] ?? 'medium',
            'status' => 'reported',
            'description' => $this->generateIncidentDescription($administration),
            'occurred_at' => $administration->administered_at ?? $administration->scheduled_time,
            'metadata' => [
                'medication_administration_id' => $administration->id,
                'prescription_id' => $administration->prescription_id,
                'medication_schedule_id' => $administration->medication_schedule_id,
                'status' => $administration->status,
                'reason' => $administration->reason_for_variance,
            ],
        ]);

        return $incident;
    }

    /**
     * Generate incident description from administration.
     */
    private function generateIncidentDescription(MedicationAdministration $administration)
    {
        $medication = $administration->prescription->medication;
        $resident = $administration->resident;
        
        $descriptions = [
            'missed' => "Missed medication administration: {$medication->name} for {$resident->full_name} at scheduled time {$administration->scheduled_time->format('H:i')}",
            'refused' => "Medication refused: {$medication->name} for {$resident->full_name}. Reason: {$administration->refusal_reason}",
            'error' => "Medication administration error: {$medication->name} for {$resident->full_name}. Details: {$administration->reason_for_variance}",
            'delayed' => "Delayed medication administration: {$medication->name} for {$resident->full_name}. Scheduled: {$administration->scheduled_time->format('H:i')}, Administered: {$administration->administered_at->format('H:i')}",
        ];

        return $descriptions[$administration->status] ?? "Medication administration issue: {$medication->name} for {$resident->full_name}";
    }
}
