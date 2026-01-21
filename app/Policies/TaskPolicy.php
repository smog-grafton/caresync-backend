<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class TaskPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any tasks.
     */
    public function viewAny(User $user): bool
    {
        // All authenticated users can view tasks (filtering is done in controller)
        return true;
    }

    /**
     * Determine whether the user can view the task.
     */
    public function view(User $user, Task $task): bool
    {
        // Admin can view all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor can view team tasks
        if ($user->hasRole('supervisor')) {
            // Can view if assigned to their role or if they manage the assigned user
            return $task->assigned_role === $user->getPrimaryRoleAttribute()?->slug
                || ($task->assigned_user_id && $this->isTeamMember($user, $task->assigned_user_id));
        }

        // Staff can view if assigned to them
        return $task->assigned_user_id === $user->id
            || ($task->assigned_role && $user->hasRole($task->assigned_role));
    }

    /**
     * Determine whether the user can create tasks.
     */
    public function create(User $user): bool
    {
        // Only admin and supervisor can create tasks
        return $user->isFacilityAdmin() || $user->hasRole('supervisor');
    }

    /**
     * Determine whether the user can update the task.
     */
    public function update(User $user, Task $task): bool
    {
        // Admin can update all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor can update team tasks
        if ($user->hasRole('supervisor')) {
            return $task->assigned_role === $user->getPrimaryRoleAttribute()?->slug
                || ($task->assigned_user_id && $this->isTeamMember($user, $task->assigned_user_id));
        }

        // Staff can only update status and proof for their own tasks
        return $task->assigned_user_id === $user->id
            || ($task->assigned_role && $user->hasRole($task->assigned_role));
    }

    /**
     * Determine whether the user can delete the task.
     */
    public function delete(User $user, Task $task): bool
    {
        // Only admin can delete tasks
        return $user->isFacilityAdmin();
    }

    /**
     * Check if a user is a team member of the supervisor
     */
    protected function isTeamMember(User $supervisor, int $userId): bool
    {
        // For now, supervisors can manage tasks for users in their business
        // This can be extended with a team relationship table later
        $supervisorBusiness = $supervisor->businesses()->first();
        $user = User::find($userId);
        
        if (!$supervisorBusiness || !$user) {
            return false;
        }

        return $user->businesses()->where('business_id', $supervisorBusiness->id)->exists();
    }
}
