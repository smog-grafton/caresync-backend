<?php

namespace App\Policies;

use App\Models\Incident;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class IncidentPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any incidents.
     */
    public function viewAny(User $user): bool
    {
        // All authenticated users can view incidents (filtering is done in controller)
        return true;
    }

    /**
     * Determine whether the user can view the incident.
     */
    public function view(User $user, Incident $incident): bool
    {
        // Admin can view all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor can view incidents in their business
        if ($user->hasRole('supervisor')) {
            $businessId = $user->businesses()->first()?->id;
            return $incident->resident->business_id == $businessId;
        }

        // Staff can view incidents they reported or for their assigned residents
        return $incident->reported_by_user_id === $user->id
            || $user->assignedResidents()->where('residents.id', $incident->resident_id)->exists();
    }

    /**
     * Determine whether the user can create incidents.
     */
    public function create(User $user): bool
    {
        // All authenticated users can report incidents
        return true;
    }

    /**
     * Determine whether the user can update the incident.
     */
    public function update(User $user, Incident $incident): bool
    {
        // Admin can update all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor can update incidents in their business
        if ($user->hasRole('supervisor')) {
            $businessId = $user->businesses()->first()?->id;
            return $incident->resident->business_id == $businessId;
        }

        // Staff can only update incidents they reported (and only if status is 'reported')
        return $incident->reported_by_user_id === $user->id 
            && $incident->status === 'reported';
    }

    /**
     * Determine whether the user can review the incident.
     */
    public function review(User $user, Incident $incident): bool
    {
        // Only admin and supervisor can review
        return $user->isFacilityAdmin() || $user->hasRole('supervisor');
    }

    /**
     * Determine whether the user can close the incident.
     */
    public function close(User $user, Incident $incident): bool
    {
        // Only admin and supervisor can close
        return $user->isFacilityAdmin() || $user->hasRole('supervisor');
    }

    /**
     * Determine whether the user can generate tasks from incident.
     */
    public function generateTasks(User $user, Incident $incident): bool
    {
        // Only admin and supervisor can generate tasks
        return $user->isFacilityAdmin() || $user->hasRole('supervisor');
    }

    /**
     * Determine whether the user can delete the incident.
     */
    public function delete(User $user, Incident $incident): bool
    {
        // Only admin can delete incidents
        return $user->isFacilityAdmin();
    }
}
