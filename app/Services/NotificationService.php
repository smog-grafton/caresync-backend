<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * Create a notification and assign it to target users.
     *
     * @param string $type Notification type (e.g., 'visit_assigned', 'incident_reported')
     * @param string $title Notification title
     * @param string $message Notification message
     * @param array $targets Array of target specifications:
     *   - 'user_ids' => [1, 2, 3] - specific user IDs
     *   - 'roles' => ['nurse', 'supervisor'] - users with these roles
     *   - 'all_staff' => true - all staff members
     *   - 'all_admins' => true - all facility admins
     *   - 'assigned_to_resident' => 123 - staff assigned to resident ID
     * @param array $data Additional data (entity_id, entity_type, action_url, etc.)
     * @param string|null $icon Icon class name
     * @param string $color Theme color (primary, error, warning, info, success)
     * @param string $priority Priority level (low, normal, high, urgent)
     * @param int|null $createdBy User ID who created the notification
     * @return Notification
     */
    public function createNotification(
        string $type,
        string $title,
        string $message,
        array $targets = [],
        array $data = [],
        ?string $icon = null,
        string $color = 'primary',
        string $priority = 'normal',
        ?int $createdBy = null
    ): Notification {
        DB::beginTransaction();
        try {
            // Create the notification
            $notification = Notification::create([
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => $data,
                'icon' => $icon ?? $this->getDefaultIcon($type),
                'color' => $color,
                'priority' => $priority,
                'created_by' => $createdBy,
            ]);

            // Get target user IDs
            $userIds = $this->getTargetUserIds($targets);

            // Create user notifications
            foreach ($userIds as $userId) {
                UserNotification::create([
                    'notification_id' => $notification->id,
                    'user_id' => $userId,
                    'role' => $this->getUserRole($userId),
                ]);
            }

            DB::commit();
            return $notification;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create notification: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Get target user IDs based on target specifications.
     */
    private function getTargetUserIds(array $targets): array
    {
        $userIds = [];

        // Specific user IDs
        if (isset($targets['user_ids']) && is_array($targets['user_ids'])) {
            $userIds = array_merge($userIds, $targets['user_ids']);
        }

        // Users by role
        if (isset($targets['roles']) && is_array($targets['roles'])) {
            $roleUserIds = User::whereHas('roles', function ($query) use ($targets) {
                $query->whereIn('slug', $targets['roles']);
            })->pluck('id')->toArray();
            $userIds = array_merge($userIds, $roleUserIds);
        }

        // All staff
        if (isset($targets['all_staff']) && $targets['all_staff']) {
            $staffUserIds = User::whereHas('roles', function ($query) {
                $query->whereIn('slug', ['caregiver', 'nurse', 'supervisor', 'doctor']);
            })->pluck('id')->toArray();
            $userIds = array_merge($userIds, $staffUserIds);
        }

        // All admins
        if (isset($targets['all_admins']) && $targets['all_admins']) {
            $adminUserIds = User::whereHas('roles', function ($query) {
                $query->where('slug', 'facility_admin');
            })->pluck('id')->toArray();
            $userIds = array_merge($userIds, $adminUserIds);
        }

        // Staff assigned to resident
        if (isset($targets['assigned_to_resident']) && $targets['assigned_to_resident']) {
            $residentId = $targets['assigned_to_resident'];
            $assignedUserIds = User::whereHas('assignedResidents', function ($query) use ($residentId) {
                $query->where('residents.id', $residentId);
            })->pluck('id')->toArray();
            $userIds = array_merge($userIds, $assignedUserIds);
        }

        // Remove duplicates
        return array_unique($userIds);
    }

    /**
     * Get default icon for notification type.
     */
    private function getDefaultIcon(string $type): string
    {
        $iconMap = [
            'visit_assigned' => 'tabler-calendar-event',
            'visit_completed' => 'tabler-check',
            'incident_reported' => 'tabler-alert-triangle',
            'task_assigned' => 'tabler-checklist',
            'task_overdue' => 'tabler-clock-exclamation',
            'care_plan_updated' => 'tabler-clipboard-check',
            'invoice_sent' => 'tabler-file-dollar',
            'payment_overdue' => 'tabler-alert-circle',
            'shift_handover' => 'tabler-arrow-right-circle',
            'alert' => 'tabler-bell',
            'medication_due' => 'tabler-pill',
            'medication_missed' => 'tabler-pill-off',
        ];

        return $iconMap[$type] ?? 'tabler-bell';
    }

    /**
     * Get user's primary role.
     */
    private function getUserRole(int $userId): ?string
    {
        $user = User::find($userId);
        return $user ? $user->role : null;
    }

    /**
     * Helper methods for common notification types
     */

    public function notifyVisitAssigned(int $visitId, array $userIds, ?int $createdBy = null): Notification
    {
        return $this->createNotification(
            type: 'visit_assigned',
            title: 'New Visit Assigned',
            message: 'You have been assigned to a new visit.',
            targets: ['user_ids' => $userIds],
            data: ['entity_type' => 'visit', 'entity_id' => $visitId, 'action_url' => "/apps/visits/view/{$visitId}"],
            icon: 'tabler-calendar-event',
            color: 'info',
            createdBy: $createdBy
        );
    }

    public function notifyIncidentReported(int $incidentId, array $targets, ?int $createdBy = null): Notification
    {
        return $this->createNotification(
            type: 'incident_reported',
            title: 'New Incident Reported',
            message: 'A new incident has been reported and requires attention.',
            targets: $targets,
            data: ['entity_type' => 'incident', 'entity_id' => $incidentId, 'action_url' => "/apps/incidents/view/{$incidentId}"],
            icon: 'tabler-alert-triangle',
            color: 'error',
            priority: 'high',
            createdBy: $createdBy
        );
    }

    public function notifyTaskOverdue(int $taskId, int $userId, ?int $createdBy = null): Notification
    {
        return $this->createNotification(
            type: 'task_overdue',
            title: 'Task Overdue',
            message: 'You have an overdue task that requires attention.',
            targets: ['user_ids' => [$userId]],
            data: ['entity_type' => 'task', 'entity_id' => $taskId, 'action_url' => "/apps/tasks/view/{$taskId}"],
            icon: 'tabler-clock-exclamation',
            color: 'warning',
            priority: 'high',
            createdBy: $createdBy
        );
    }

    public function notifyCarePlanUpdated(int $carePlanId, array $targets, ?int $createdBy = null): Notification
    {
        return $this->createNotification(
            type: 'care_plan_updated',
            title: 'Care Plan Updated',
            message: 'A care plan has been updated.',
            targets: $targets,
            data: ['entity_type' => 'care_plan', 'entity_id' => $carePlanId, 'action_url' => "/apps/care-plans/view/{$carePlanId}"],
            icon: 'tabler-clipboard-check',
            color: 'info',
            createdBy: $createdBy
        );
    }

    public function notifyInvoiceSent(int $invoiceId, int $userId, ?int $createdBy = null): Notification
    {
        return $this->createNotification(
            type: 'invoice_sent',
            title: 'Invoice Sent',
            message: 'An invoice has been sent.',
            targets: ['user_ids' => [$userId]],
            data: ['entity_type' => 'invoice', 'entity_id' => $invoiceId, 'action_url' => "/apps/invoice/preview/{$invoiceId}"],
            icon: 'tabler-file-dollar',
            color: 'success',
            createdBy: $createdBy
        );
    }

    public function notifyPaymentOverdue(int $invoiceId, int $userId, ?int $createdBy = null): Notification
    {
        return $this->createNotification(
            type: 'payment_overdue',
            title: 'Payment Overdue',
            message: 'A payment is overdue and requires attention.',
            targets: ['user_ids' => [$userId]],
            data: ['entity_type' => 'invoice', 'entity_id' => $invoiceId, 'action_url' => "/apps/invoice/preview/{$invoiceId}"],
            icon: 'tabler-alert-circle',
            color: 'error',
            priority: 'high',
            createdBy: $createdBy
        );
    }
}
