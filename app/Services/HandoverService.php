<?php

namespace App\Services;

use App\Models\Handover;
use App\Models\Resident;
use App\Models\MedicationAdministration;
use App\Models\Incident;
use App\Models\Task;
use App\Models\RiskRegister;
use App\Models\CareNote;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class HandoverService
{
    /**
     * Aggregate outstanding items for a handover
     *
     * @param int $residentId
     * @param string|null $shiftStart
     * @param string|null $shiftEnd
     * @return array
     */
    public function aggregateOutstandingItems(int $residentId, ?string $shiftStart = null, ?string $shiftEnd = null): array
    {
        $shiftStart = $shiftStart ?? Carbon::now()->startOfDay();
        $shiftEnd = $shiftEnd ?? Carbon::now()->endOfDay();

        return [
            'outstanding_medications' => $this->getOutstandingMedications($residentId, $shiftStart, $shiftEnd),
            'outstanding_tasks' => $this->getOutstandingTasks($residentId, $shiftStart, $shiftEnd),
            'open_incidents' => $this->getOpenIncidents($residentId, $shiftStart, $shiftEnd),
            'high_risk_flags' => $this->getHighRiskFlags($residentId),
            'care_observations' => $this->getRecentCareObservations($residentId, $shiftStart, $shiftEnd),
        ];
    }

    /**
     * Get outstanding medications for handover
     *
     * @param int $residentId
     * @param string $shiftStart
     * @param string $shiftEnd
     * @return array
     */
    protected function getOutstandingMedications(int $residentId, string $shiftStart, string $shiftEnd): array
    {
        $outstandingMeds = MedicationAdministration::with(['schedule.medication'])
            ->whereHas('schedule', function ($q) use ($residentId) {
                $q->where('resident_id', $residentId);
            })
            ->whereIn('status', ['scheduled', 'missed', 'refused'])
            ->whereBetween('scheduled_time', [$shiftStart, $shiftEnd])
            ->orderBy('scheduled_time')
            ->get()
            ->map(function ($admin) {
                return [
                    'id' => $admin->id,
                    'medication_name' => $admin->schedule->medication->name ?? 'Unknown',
                    'dosage' => $admin->dosage ?? $admin->schedule->dosage,
                    'scheduled_time' => $admin->scheduled_time,
                    'status' => $admin->status,
                    'reason' => $admin->reason,
                ];
            });

        return $outstandingMeds->toArray();
    }

    /**
     * Get outstanding tasks for handover
     *
     * @param int $residentId
     * @param string $shiftStart
     * @param string $shiftEnd
     * @return array
     */
    protected function getOutstandingTasks(int $residentId, string $shiftStart, string $shiftEnd): array
    {
        $outstandingTasks = Task::where('resident_id', $residentId)
            ->whereIn('status', ['pending', 'in_progress'])
            ->where(function ($q) use ($shiftStart, $shiftEnd) {
                $q->whereBetween('due_date', [$shiftStart, $shiftEnd])
                  ->orWhere('due_date', '<', $shiftStart); // Overdue tasks
            })
            ->orderBy('priority', 'desc')
            ->orderBy('due_date')
            ->get()
            ->map(function ($task) {
                return [
                    'id' => $task->id,
                    'title' => $task->title,
                    'description' => $task->description,
                    'priority' => $task->priority,
                    'due_date' => $task->due_date,
                    'status' => $task->status,
                    'is_overdue' => $task->due_date && Carbon::parse($task->due_date)->isPast(),
                ];
            });

        return $outstandingTasks->toArray();
    }

    /**
     * Get open incidents for handover
     *
     * @param int $residentId
     * @param string $shiftStart
     * @param string $shiftEnd
     * @return array
     */
    protected function getOpenIncidents(int $residentId, string $shiftStart, string $shiftEnd): array
    {
        $openIncidents = Incident::where('resident_id', $residentId)
            ->whereNotIn('status', ['actioned', 'closed'])
            ->where(function ($q) use ($shiftStart, $shiftEnd) {
                $q->whereBetween('occurred_at', [$shiftStart, $shiftEnd])
                  ->orWhere('occurred_at', '<', $shiftStart); // Earlier open incidents
            })
            ->orderBy('severity', 'desc')
            ->orderBy('occurred_at', 'desc')
            ->get()
            ->map(function ($incident) {
                return [
                    'id' => $incident->id,
                    'type' => $incident->type,
                    'severity' => $incident->severity,
                    'description' => $incident->description,
                    'occurred_at' => $incident->occurred_at,
                    'status' => $incident->status,
                    'immediate_action_taken' => $incident->immediate_action_taken,
                    'follow_up_required' => $incident->follow_up_required,
                ];
            });

        return $openIncidents->toArray();
    }

    /**
     * Get high-risk flags for handover
     *
     * @param int $residentId
     * @return array
     */
    protected function getHighRiskFlags(int $residentId): array
    {
        $highRisks = RiskRegister::where('resident_id', $residentId)
            ->where('active', true)
            ->whereIn('severity', ['high', 'critical'])
            ->orderBy('severity', 'desc')
            ->get()
            ->map(function ($risk) {
                return [
                    'id' => $risk->id,
                    'risk_type' => $risk->risk_type,
                    'severity' => $risk->severity,
                    'title' => $risk->title,
                    'description' => $risk->description,
                    'mitigation_plan' => $risk->mitigation_plan,
                    'interventions' => $risk->interventions,
                ];
            });

        return $highRisks->toArray();
    }

    /**
     * Get recent care observations for handover
     *
     * @param int $residentId
     * @param string $shiftStart
     * @param string $shiftEnd
     * @return array
     */
    protected function getRecentCareObservations(int $residentId, string $shiftStart, string $shiftEnd): array
    {
        $careNotes = CareNote::where('resident_id', $residentId)
            ->whereBetween('created_at', [$shiftStart, $shiftEnd])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($note) {
                return [
                    'id' => $note->id,
                    'mood' => $note->mood,
                    'condition_summary' => $note->condition_summary,
                    'observations' => $note->observations,
                    'risks_noted' => $note->risks_noted,
                    'created_at' => $note->created_at,
                ];
            });

        return $careNotes->toArray();
    }

    /**
     * Get pending handovers for a staff member
     *
     * @param int $staffId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getPendingHandoversForStaff(int $staffId)
    {
        return Handover::with(['resident', 'fromStaff', 'toStaff'])
            ->where('to_staff_id', $staffId)
            ->where('status', 'pending')
            ->orderBy('shift_start', 'desc')
            ->get();
    }

    /**
     * Create a handover with aggregated data
     *
     * @param array $data
     * @return Handover
     */
    public function createHandoverWithAggregation(array $data): Handover
    {
        // Aggregate outstanding items if not provided
        if (!isset($data['outstanding_medications']) || !isset($data['outstanding_tasks'])) {
            $aggregated = $this->aggregateOutstandingItems(
                $data['resident_id'],
                $data['shift_start'] ?? null,
                $data['shift_end'] ?? null
            );

            $data = array_merge($aggregated, $data);
        }

        return Handover::create($data);
    }

    /**
     * Get handover statistics for a business
     *
     * @param int $businessId
     * @param string|null $dateFrom
     * @param string|null $dateTo
     * @return array
     */
    public function getHandoverStatistics(int $businessId, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $dateFrom = $dateFrom ?? Carbon::now()->subDays(30)->format('Y-m-d');
        $dateTo = $dateTo ?? Carbon::now()->format('Y-m-d');

        $totalHandovers = Handover::where('business_id', $businessId)
            ->whereBetween('shift_start', [$dateFrom, $dateTo])
            ->count();

        $acknowledgedHandovers = Handover::where('business_id', $businessId)
            ->whereBetween('shift_start', [$dateFrom, $dateTo])
            ->whereIn('status', ['acknowledged', 'reviewed'])
            ->count();

        $pendingHandovers = Handover::where('business_id', $businessId)
            ->whereBetween('shift_start', [$dateFrom, $dateTo])
            ->where('status', 'pending')
            ->count();

        $acknowledgmentRate = $totalHandovers > 0 
            ? round(($acknowledgedHandovers / $totalHandovers) * 100, 2)
            : 0;

        $avgAcknowledgmentTime = Handover::where('business_id', $businessId)
            ->whereBetween('shift_start', [$dateFrom, $dateTo])
            ->whereNotNull('acknowledged_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, shift_end, acknowledged_at)) as avg_minutes')
            ->value('avg_minutes');

        return [
            'total_handovers' => $totalHandovers,
            'acknowledged_handovers' => $acknowledgedHandovers,
            'pending_handovers' => $pendingHandovers,
            'acknowledgment_rate' => $acknowledgmentRate,
            'avg_acknowledgment_time_minutes' => round($avgAcknowledgmentTime ?? 0, 2),
        ];
    }
}
