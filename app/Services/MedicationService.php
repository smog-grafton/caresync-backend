<?php

namespace App\Services;

use App\Models\Prescription;
use App\Models\MedicationSchedule;
use App\Models\MedicationAdministration;
use App\Models\Task;
use App\Models\Resident;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * Service for medication-related business logic
 * Handles schedule generation, task creation, and administration workflows
 */
class MedicationService
{
    /**
     * Generate tasks from medication schedules for a date range
     * 
     * @param Prescription $prescription
     * @param Carbon $startDate
     * @param Carbon $endDate
     * @return array Generated task IDs
     */
    public function generateTasksFromSchedules(Prescription $prescription, Carbon $startDate, Carbon $endDate): array
    {
        if ($prescription->status !== 'active') {
            return [];
        }

        try {
            DB::beginTransaction();

            $generatedTaskIds = [];
            $schedules = $prescription->activeSchedules;

            foreach ($schedules as $schedule) {
                $currentDate = $startDate->copy();
                
                while ($currentDate <= $endDate) {
                    // Check if schedule applies to this day
                    $dayName = $currentDate->format('l'); // Monday, Tuesday, etc.
                    
                    if ($schedule->appliesToDay($dayName)) {
                        // Create task for this scheduled dose
                        $scheduledDateTime = Carbon::parse($currentDate->format('Y-m-d') . ' ' . $schedule->scheduled_time);
                        
                        // Check if task already exists
                        $existingTask = Task::where('resident_id', $prescription->resident_id)
                            ->where('title', 'like', '%' . $prescription->medication->name . '%')
                            ->where('due_date', $scheduledDateTime)
                            ->where('status', '!=', 'completed')
                            ->first();

                        if (!$existingTask) {
                            $task = Task::create([
                                'resident_id' => $prescription->resident_id,
                                'care_plan_id' => $prescription->care_plan_id,
                                'title' => "Administer {$prescription->medication->name} {$prescription->dosage}",
                                'description' => "Medication: {$prescription->medication->name}\nDosage: {$prescription->dosage}\nRoute: {$prescription->route}\n" . ($prescription->instructions ? "Instructions: {$prescription->instructions}" : ''),
                                'assigned_role' => $this->getRoleForRoute($prescription->route),
                                'due_date' => $scheduledDateTime,
                                'priority' => $prescription->is_prn ? 'normal' : 'high',
                                'status' => 'pending',
                                'created_by' => $prescription->created_by,
                            ]);

                            $generatedTaskIds[] = $task->id;
                        }
                    }

                    $currentDate->addDay();
                }
            }

            DB::commit();
            return $generatedTaskIds;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Get appropriate role for medication route
     */
    private function getRoleForRoute(string $route): string
    {
        $routeRoleMap = [
            'iv' => 'nurse',
            'im' => 'nurse',
            'inhalation' => 'nurse',
            'oral' => 'caregiver',
            'topical' => 'caregiver',
            'rectal' => 'nurse',
            'sublingual' => 'nurse',
        ];

        return $routeRoleMap[$route] ?? 'nurse';
    }

    /**
     * Check for duplicate administrations
     * 
     * @param MedicationSchedule $schedule
     * @param Carbon $scheduledTime
     * @return bool
     */
    public function isDuplicateAdministration(MedicationSchedule $schedule, Carbon $scheduledTime): bool
    {
        return MedicationAdministration::where('medication_schedule_id', $schedule->id)
            ->whereDate('scheduled_time', $scheduledTime->format('Y-m-d'))
            ->whereTime('scheduled_time', $scheduledTime->format('H:i:s'))
            ->where('status', 'given')
            ->whereNull('deleted_at')
            ->exists();
    }

    /**
     * Get scheduled medications for a visit
     * 
     * @param int $visitId
     * @return array
     */
    public function getScheduledMedicationsForVisit(int $visitId): array
    {
        $visit = \App\Models\Visit::with('resident')->findOrFail($visitId);
        $resident = $visit->resident;

        $visitDate = Carbon::parse($visit->visit_date);
        $visitStartTime = $visit->start_time;
        $visitEndTime = $visit->end_time ?? $visit->start_time;

        // Get active prescriptions
        $prescriptions = Prescription::where('resident_id', $resident->id)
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
                $scheduledTime = Carbon::parse($visitDate->format('Y-m-d') . ' ' . $schedule->scheduled_time);
                
                // Check if scheduled time falls within visit window
                $scheduleTimeOnly = $schedule->scheduled_time;
                if ($scheduleTimeOnly >= $visitStartTime && $scheduleTimeOnly <= $visitEndTime) {
                    // Check if already administered
                    $administered = $this->isDuplicateAdministration($schedule, $scheduledTime);

                    $scheduledMeds[] = [
                        'schedule' => $schedule,
                        'prescription' => $prescription,
                        'medication' => $prescription->medication,
                        'scheduled_time' => $scheduledTime,
                        'already_administered' => $administered,
                    ];
                }
            }
        }

        return $scheduledMeds;
    }

    /**
     * Calculate medication adherence for a resident
     * 
     * @param Resident $resident
     * @param Carbon $startDate
     * @param Carbon $endDate
     * @return array
     */
    public function calculateAdherence(Resident $resident, Carbon $startDate, Carbon $endDate): array
    {
        $prescriptions = Prescription::where('resident_id', $resident->id)
            ->where('status', 'active')
            ->where('start_date', '<=', $endDate)
            ->where(function($q) use ($startDate) {
                $q->whereNull('end_date')
                  ->orWhere('end_date', '>=', $startDate);
            })
            ->with(['activeSchedules', 'administrations' => function($q) use ($startDate, $endDate) {
                $q->whereBetween('scheduled_time', [$startDate, $endDate]);
            }])
            ->get();

        $totalScheduled = 0;
        $totalGiven = 0;
        $totalMissed = 0;
        $totalRefused = 0;

        foreach ($prescriptions as $prescription) {
            foreach ($prescription->activeSchedules as $schedule) {
                $currentDate = $startDate->copy();
                
                while ($currentDate <= $endDate) {
                    $dayName = $currentDate->format('l');
                    
                    if ($schedule->appliesToDay($dayName)) {
                        $totalScheduled++;
                        
                        $scheduledTime = Carbon::parse($currentDate->format('Y-m-d') . ' ' . $schedule->scheduled_time);
                        $administration = MedicationAdministration::where('medication_schedule_id', $schedule->id)
                            ->whereDate('scheduled_time', $scheduledTime->format('Y-m-d'))
                            ->whereTime('scheduled_time', $scheduledTime->format('H:i:s'))
                            ->first();

                        if ($administration) {
                            if ($administration->status === 'given') {
                                $totalGiven++;
                            } elseif ($administration->status === 'missed') {
                                $totalMissed++;
                            } elseif ($administration->status === 'refused') {
                                $totalRefused++;
                            }
                        } else {
                            // No administration record - check if date is in past
                            if ($scheduledTime < now()) {
                                $totalMissed++;
                            }
                        }
                    }

                    $currentDate->addDay();
                }
            }
        }

        $adherenceRate = $totalScheduled > 0 
            ? ($totalGiven / $totalScheduled) * 100 
            : 0;

        return [
            'total_scheduled' => $totalScheduled,
            'total_given' => $totalGiven,
            'total_missed' => $totalMissed,
            'total_refused' => $totalRefused,
            'adherence_rate' => round($adherenceRate, 2),
        ];
    }
}
