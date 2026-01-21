<?php

namespace App\Services;

use App\Models\BillableEvent;
use App\Models\CarePlan;
use App\Models\CarePlanBillingRule;
use App\Models\Visit;
use App\Models\Incident;
use App\Models\Task;
use App\Models\MedicationAdministration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class BillableEventService
{
    /**
     * Create billable event from a visit
     */
    public function createFromVisit(Visit $visit): ?BillableEvent
    {
        try {
            $carePlan = CarePlan::where('resident_id', $visit->resident_id)
                ->where('status', 'active')
                ->first();
            
            if (!$carePlan) {
                return null; // No active care plan, no billing
            }

            $billingRule = $carePlan->billingRule;
            
            if (!$billingRule || !$billingRule->is_active || !$billingRule->shouldBill('visit')) {
                return null; // Billing not configured or visits not billable
            }

            $rate = $billingRule->getRate('visit');
            if ($rate <= 0) {
                return null; // No rate set
            }

            return BillableEvent::create([
                'business_id' => $visit->resident->business_id,
                'resident_id' => $visit->resident_id,
                'care_plan_id' => $carePlan->id,
                'source_type' => 'visit',
                'source_id' => $visit->id,
                'description' => "Visit on {$visit->visit_date}",
                'quantity' => 1,
                'unit_rate' => $rate,
                'total_amount' => $rate,
                'status' => $billingRule->auto_generate ? 'approved' : 'pending',
                'occurred_at' => $visit->completed_at ?? now(),
                'billing_period_start' => now()->startOfMonth(),
                'billing_period_end' => now()->endOfMonth(),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create billable event from visit: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Create billable event from an incident
     */
    public function createFromIncident(Incident $incident): ?BillableEvent
    {
        try {
            $carePlan = CarePlan::where('resident_id', $incident->resident_id)
                ->where('status', 'active')
                ->first();
            
            if (!$carePlan) {
                return null;
            }

            $billingRule = $carePlan->billingRule;
            
            if (!$billingRule || !$billingRule->is_active || !$billingRule->shouldBill('incident')) {
                return null;
            }

            // Check incident billing trigger
            if ($billingRule->incident_billing_trigger === 'high_severity' && !in_array($incident->severity, ['high', 'critical'])) {
                return null;
            }

            if ($billingRule->incident_billing_trigger === 'none') {
                return null;
            }

            $rate = $billingRule->getRate('incident');
            if ($rate <= 0) {
                return null;
            }

            return BillableEvent::create([
                'business_id' => $incident->resident->business_id,
                'resident_id' => $incident->resident_id,
                'care_plan_id' => $carePlan->id,
                'source_type' => 'incident',
                'source_id' => $incident->id,
                'description' => "Incident: {$incident->type} ({$incident->severity} severity)",
                'quantity' => 1,
                'unit_rate' => $rate,
                'total_amount' => $rate,
                'status' => $billingRule->auto_generate ? 'approved' : 'pending',
                'occurred_at' => $incident->occurred_at,
                'billing_period_start' => now()->startOfMonth(),
                'billing_period_end' => now()->endOfMonth(),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create billable event from incident: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Create billable event from a task
     */
    public function createFromTask(Task $task): ?BillableEvent
    {
        try {
            if (!$task->care_plan_id) {
                return null; // Task not linked to care plan
            }

            $carePlan = CarePlan::find($task->care_plan_id);
            if (!$carePlan || $carePlan->status !== 'active') {
                return null;
            }

            $billingRule = $carePlan->billingRule;
            
            if (!$billingRule || !$billingRule->is_active || !$billingRule->shouldBill('task')) {
                return null;
            }

            $rate = $billingRule->getRate('task');
            if ($rate <= 0) {
                return null;
            }

            return BillableEvent::create([
                'business_id' => $task->resident->business_id,
                'resident_id' => $task->resident_id,
                'care_plan_id' => $carePlan->id,
                'source_type' => 'task',
                'source_id' => $task->id,
                'description' => "Task: {$task->title}",
                'quantity' => 1,
                'unit_rate' => $rate,
                'total_amount' => $rate,
                'status' => $billingRule->auto_generate ? 'approved' : 'pending',
                'occurred_at' => $task->completed_at ?? now(),
                'billing_period_start' => now()->startOfMonth(),
                'billing_period_end' => now()->endOfMonth(),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create billable event from task: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Create billable event from medication administration
     */
    public function createFromMedication(MedicationAdministration $medication): ?BillableEvent
    {
        try {
            $carePlan = CarePlan::where('resident_id', $medication->resident_id)
                ->where('status', 'active')
                ->first();
            
            if (!$carePlan) {
                return null;
            }

            $billingRule = $carePlan->billingRule;
            
            if (!$billingRule || !$billingRule->is_active || !$billingRule->shouldBill('medication')) {
                return null;
            }

            $rate = $billingRule->getRate('medication');
            if ($rate <= 0) {
                return null;
            }

            $medicationName = 'Unknown';
            if ($medication->medicationSchedule && $medication->medicationSchedule->medication) {
                $medicationName = $medication->medicationSchedule->medication->name ?? 'Unknown';
            }

            return BillableEvent::create([
                'business_id' => $medication->resident->business_id,
                'resident_id' => $medication->resident_id,
                'care_plan_id' => $carePlan->id,
                'source_type' => 'medication',
                'source_id' => $medication->id,
                'description' => "Medication: {$medicationName}",
                'quantity' => 1,
                'unit_rate' => $rate,
                'total_amount' => $rate,
                'status' => $billingRule->auto_generate ? 'approved' : 'pending',
                'occurred_at' => $medication->administered_at ?? now(),
                'billing_period_start' => now()->startOfMonth(),
                'billing_period_end' => now()->endOfMonth(),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create billable event from medication: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Approve a billable event
     */
    public function approve(BillableEvent $event, int $approvedBy): bool
    {
        try {
            $event->update([
                'status' => 'approved',
                'approved_by' => $approvedBy,
                'approved_at' => now(),
            ]);
            return true;
        } catch (\Exception $e) {
            Log::error('Failed to approve billable event: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Reject a billable event
     */
    public function reject(BillableEvent $event, string $reason): bool
    {
        try {
            $event->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
            ]);
            return true;
        } catch (\Exception $e) {
            Log::error('Failed to reject billable event: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get pending billable events for a resident
     */
    public function getPendingForResident(int $residentId): \Illuminate\Database\Eloquent\Collection
    {
        return BillableEvent::where('resident_id', $residentId)
            ->where('status', 'pending')
            ->orderBy('occurred_at', 'desc')
            ->get();
    }

    /**
     * Get approved billable events ready for invoicing
     */
    public function getApprovedForInvoicing(int $businessId, ?int $residentId = null): \Illuminate\Database\Eloquent\Collection
    {
        $query = BillableEvent::where('business_id', $businessId)
            ->where('status', 'approved')
            ->whereNull('invoice_id');

        if ($residentId) {
            $query->where('resident_id', $residentId);
        }

        return $query->orderBy('occurred_at', 'asc')->get();
    }
}
