<?php

namespace App\Services;

use App\Models\CarePlan;
use App\Models\CarePlanTask;
use App\Models\Task;
use App\Models\TaskLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

/**
 * Service for generating tasks from care plans
 * This service creates tasks based on care plan interventions and frequencies
 */
class CarePlanTaskService
{
    /**
     * Generate tasks for a care plan
     * 
     * @param CarePlan $carePlan
     * @param bool $regenerate If true, delete existing tasks and regenerate
     * @return array Generated task IDs
     */
    public function generateTasks(CarePlan $carePlan, bool $regenerate = false): array
    {
        if ($carePlan->status !== 'active') {
            return [];
        }

        try {
            DB::beginTransaction();

            // Delete existing tasks if regenerating
            if ($regenerate) {
                $this->deleteTasksForCarePlan($carePlan);
            }

            $generatedTaskIds = [];
            // Ensure interventions is an array (handle JSON string or array)
            $interventions = is_string($carePlan->interventions) 
                ? json_decode($carePlan->interventions, true) 
                : ($carePlan->interventions ?? []);
            // Ensure frequency is an array
            $frequency = is_string($carePlan->frequency) 
                ? json_decode($carePlan->frequency, true) 
                : ($carePlan->frequency ?? []);
            // Ensure responsible_roles is an array
            $responsibleRoles = is_string($carePlan->responsible_roles) 
                ? json_decode($carePlan->responsible_roles, true) 
                : ($carePlan->responsible_roles ?? []);

            if (empty($interventions)) {
                DB::commit();
                return [];
            }

            // Determine date range for task generation
            $startDate = $carePlan->started_at ? Carbon::parse($carePlan->started_at) : Carbon::today();
            $endDate = $carePlan->next_review_date 
                ? Carbon::parse($carePlan->next_review_date) 
                : $startDate->copy()->addMonths(3); // Default 3 months ahead

            // Generate tasks for each intervention
            foreach ($interventions as $interventionIndex => $intervention) {
                $interventionKey = "intervention_{$interventionIndex}";
                $taskDates = $this->calculateTaskDates(
                    $intervention,
                    $frequency,
                    $startDate,
                    $endDate
                );

                foreach ($taskDates as $taskDate) {
                    // Create task record (if tasks table exists)
                    $task = $this->createTaskRecord($carePlan, $intervention, $taskDate, $responsibleRoles);
                    
                    if ($task) {
                        // Link to care plan
                        CarePlanTask::create([
                            'care_plan_id' => $carePlan->id,
                            'task_id' => $task->id,
                            'intervention_key' => $interventionKey,
                            'scheduled_date' => $taskDate->format('Y-m-d'),
                            'status' => 'pending'
                        ]);

                        $generatedTaskIds[] = $task->id;
                    }
                }
            }

            DB::commit();
            return $generatedTaskIds;
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to generate tasks for care plan: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Calculate task dates based on intervention frequency
     * 
     * @param array $intervention
     * @param array $frequency
     * @param Carbon $startDate
     * @param Carbon $endDate
     * @return array Array of Carbon dates
     */
    protected function calculateTaskDates(
        array $intervention,
        array $frequency,
        Carbon $startDate,
        Carbon $endDate
    ): array {
        $dates = [];
        $interventionFreq = $intervention['frequency'] ?? 'daily';
        $planFreqType = $frequency['type'] ?? 'daily';

        // Use intervention-specific frequency if available, otherwise use plan frequency
        $effectiveFreq = $interventionFreq !== 'daily' ? $interventionFreq : $planFreqType;

        $currentDate = $startDate->copy();

        while ($currentDate->lte($endDate)) {
            $shouldCreate = false;

            switch ($effectiveFreq) {
                case 'daily':
                    $shouldCreate = true;
                    break;

                case 'twice_daily':
                    // Create morning and afternoon tasks
                    $dates[] = $currentDate->copy()->setTime(9, 0); // Morning
                    $dates[] = $currentDate->copy()->setTime(14, 0); // Afternoon
                    $currentDate->addDay();
                    continue 2;

                case 'weekly':
                    $planDays = $frequency['days'] ?? [];
                    $dayName = strtolower($currentDate->format('l'));
                    if (in_array($dayName, $planDays)) {
                        $shouldCreate = true;
                    }
                    break;

                case 'as_needed':
                    // Don't auto-generate, staff will create as needed
                    $currentDate->addDay();
                    continue 2;

                default:
                    $shouldCreate = false;
            }

            if ($shouldCreate) {
                // Set time if specified in intervention
                $time = $intervention['time'] ?? '09:00';
                $timeParts = explode(':', $time);
                $dates[] = $currentDate->copy()->setTime(
                    (int)($timeParts[0] ?? 9),
                    (int)($timeParts[1] ?? 0)
                );
            }

            $currentDate->addDay();
        }

        return $dates;
    }

    /**
     * Create a task record
     * 
     * @param CarePlan $carePlan
     * @param array $intervention
     * @param Carbon $taskDate
     * @param array $responsibleRoles
     * @return Task|null
     */
    protected function createTaskRecord(
        CarePlan $carePlan,
        array $intervention,
        Carbon $taskDate,
        array $responsibleRoles
    ) {
        // Create task
        $task = Task::create([
            'resident_id' => $carePlan->resident_id,
            'care_plan_id' => $carePlan->id,
            'title' => $intervention['name'] ?? 'Care Plan Intervention',
            'description' => $intervention['description'] ?? '',
            'due_date' => $taskDate,
            'assigned_role' => !empty($responsibleRoles) ? $responsibleRoles[0] : null,
            'priority' => $this->determinePriority($intervention),
            'status' => 'pending',
            'created_by' => $carePlan->created_by,
        ]);

        // Log task creation
        if (Schema::hasTable('task_logs')) {
            TaskLog::create([
                'task_id' => $task->id,
                'user_id' => $carePlan->created_by ?? 1,
                'action' => 'created',
                'notes' => 'Task generated from care plan intervention',
                'created_at' => now(),
            ]);
        }

        return $task;
    }

    /**
     * Determine task priority based on intervention
     */
    protected function determinePriority(array $intervention): string
    {
        // You can add logic here to determine priority based on intervention type
        // For now, default to 'normal'
        return 'normal';
    }

    /**
     * Delete all tasks for a care plan
     * 
     * @param CarePlan $carePlan
     * @return void
     */
    public function deleteTasksForCarePlan(CarePlan $carePlan): void
    {
        // Delete care plan task links
        CarePlanTask::where('care_plan_id', $carePlan->id)->delete();

        // Delete actual tasks
        Task::where('care_plan_id', $carePlan->id)->delete();
    }

    /**
     * Update tasks when care plan is updated
     * 
     * @param CarePlan $carePlan
     * @return void
     */
    public function updateTasksForCarePlan(CarePlan $carePlan): void
    {
        // Regenerate tasks if plan is active
        if ($carePlan->status === 'active') {
            $this->generateTasks($carePlan, true);
        } else {
            // Mark future tasks as cancelled
            CarePlanTask::where('care_plan_id', $carePlan->id)
                ->where('scheduled_date', '>', now())
                ->where('status', 'pending')
                ->update(['status' => 'cancelled']);
        }
    }
}
