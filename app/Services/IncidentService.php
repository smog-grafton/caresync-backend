<?php

namespace App\Services;

use App\Models\Incident;
use App\Models\Task;
use App\Models\IncidentTask;
use App\Models\TaskLog;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * Service for generating tasks from incidents
 * This service creates tasks based on incident outcomes and recommendations
 */
class IncidentService
{
    /**
     * Generate tasks from an incident
     * 
     * @param Incident $incident
     * @param array $taskDefinitions Array of task definitions
     * @param int|null $createdBy User ID who is generating the tasks
     * @return array Generated task IDs
     */
    public function generateTasks(Incident $incident, array $taskDefinitions, ?int $createdBy = null): array
    {
        try {
            DB::beginTransaction();

            $generatedTaskIds = [];

            foreach ($taskDefinitions as $taskDef) {
                // Validate required fields
                if (empty($taskDef['title']) || empty($taskDef['due_date'])) {
                    continue;
                }

                // Create the task
                $task = Task::create([
                    'resident_id' => $incident->resident_id,
                    'care_plan_id' => $taskDef['care_plan_id'] ?? null,
                    'title' => $taskDef['title'],
                    'description' => $taskDef['description'] ?? "Task generated from incident: {$incident->type}",
                    'assigned_user_id' => $taskDef['assigned_user_id'] ?? null,
                    'assigned_role' => $taskDef['assigned_role'] ?? null,
                    'due_date' => Carbon::parse($taskDef['due_date']),
                    'priority' => $taskDef['priority'] ?? $this->mapSeverityToPriority($incident->severity),
                    'status' => 'pending',
                    'created_by' => $createdBy ?? $incident->reported_by_user_id,
                ]);

                // Link task to incident
                IncidentTask::create([
                    'incident_id' => $incident->id,
                    'task_id' => $task->id,
                    'task_type' => $taskDef['task_type'] ?? 'corrective_action',
                ]);

                // Log task creation
                TaskLog::create([
                    'task_id' => $task->id,
                    'user_id' => $createdBy ?? $incident->reported_by_user_id,
                    'action' => 'created',
                    'notes' => "Task generated from incident #{$incident->id}",
                    'created_at' => now(),
                ]);

                $generatedTaskIds[] = $task->id;
            }

            DB::commit();

            return $generatedTaskIds;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Generate default tasks based on incident type and severity
     * 
     * @param Incident $incident
     * @param int|null $createdBy
     * @return array Generated task IDs
     */
    public function generateDefaultTasks(Incident $incident, ?int $createdBy = null): array
    {
        $taskDefinitions = [];

        // Common tasks for all incidents
        $taskDefinitions[] = [
            'title' => "Review incident: {$incident->type}",
            'description' => "Review and document incident #{$incident->id}",
            'assigned_role' => 'supervisor',
            'due_date' => now()->addHours(24),
            'priority' => $this->mapSeverityToPriority($incident->severity),
            'task_type' => 'review',
        ];

        // Type-specific tasks
        switch ($incident->type) {
            case 'fall':
                $taskDefinitions[] = [
                    'title' => 'Mobility assessment',
                    'description' => 'Conduct mobility assessment following fall incident',
                    'assigned_role' => 'nurse',
                    'due_date' => now()->addHours(2),
                    'priority' => 'high',
                    'task_type' => 'corrective_action',
                ];
                $taskDefinitions[] = [
                    'title' => 'Environmental safety check',
                    'description' => 'Check environment for hazards that may have contributed to fall',
                    'assigned_role' => 'supervisor',
                    'due_date' => now()->addHours(4),
                    'priority' => 'high',
                    'task_type' => 'preventive_measure',
                ];
                break;

            case 'medication_error':
                $taskDefinitions[] = [
                    'title' => 'Medication review',
                    'description' => 'Review medication administration procedures',
                    'assigned_role' => 'nurse',
                    'due_date' => now()->addHours(2),
                    'priority' => 'urgent',
                    'task_type' => 'corrective_action',
                ];
                break;

            case 'safeguarding_concern':
                $taskDefinitions[] = [
                    'title' => 'Safeguarding investigation',
                    'description' => 'Investigate safeguarding concern',
                    'assigned_role' => 'supervisor',
                    'due_date' => now()->addHours(1),
                    'priority' => 'urgent',
                    'task_type' => 'corrective_action',
                ];
                break;

            case 'injury_wound':
                $taskDefinitions[] = [
                    'title' => 'Wound assessment and care',
                    'description' => 'Assess and provide care for injury/wound',
                    'assigned_role' => 'nurse',
                    'due_date' => now()->addHours(1),
                    'priority' => 'high',
                    'task_type' => 'corrective_action',
                ];
                break;
        }

        // High severity incidents get additional follow-up
        if (in_array($incident->severity, ['high', 'critical'])) {
            $taskDefinitions[] = [
                'title' => '48-hour observation period',
                'description' => 'Monitor resident for 48 hours following incident',
                'assigned_role' => 'caregiver',
                'due_date' => now()->addHours(48),
                'priority' => 'normal',
                'task_type' => 'follow_up',
            ];
        }

        return $this->generateTasks($incident, $taskDefinitions, $createdBy);
    }

    /**
     * Map incident severity to task priority
     */
    private function mapSeverityToPriority(string $severity): string
    {
        return match($severity) {
            'critical' => 'urgent',
            'high' => 'high',
            'medium' => 'normal',
            'low' => 'low',
            default => 'normal',
        };
    }
}
