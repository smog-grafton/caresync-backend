<?php

namespace App\Policies;

use App\Models\ProgressNote;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProgressNotePolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        // All authenticated users can hit the index endpoint,
        // filtering is applied in the controller based on role and assignments.
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ProgressNote $progressNote): bool
    {
        // Admin can view all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor, nurse, doctor can view all notes for residents in their business
        if ($user->hasRole('supervisor') || $user->hasRole('nurse') || $user->hasRole('doctor')) {
            $businessId = $user->businesses()->first()?->id;

            return $businessId && $progressNote->resident && $progressNote->resident->business_id == $businessId;
        }

        // Frontline staff have read-only access for assigned residents
        return $user->assignedResidents()->where('residents.id', $progressNote->resident_id)->exists();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        // Only clinical roles and senior staff can author progress notes
        return $user->isFacilityAdmin()
            || $user->hasRole('supervisor')
            || $user->hasRole('nurse')
            || $user->hasRole('doctor');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, ProgressNote $progressNote): bool
    {
        // Admin can update all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor, nurse, doctor can update notes they authored in their business
        if ($user->hasRole('supervisor') || $user->hasRole('nurse') || $user->hasRole('doctor')) {
            $businessId = $user->businesses()->first()?->id;

            return $businessId
                && $progressNote->resident
                && $progressNote->resident->business_id == $businessId
                && $progressNote->author_id === $user->id;
        }

        // Frontline staff cannot edit clinical summaries
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ProgressNote $progressNote): bool
    {
        // Only facility admin can soft-delete notes (for audit visibility)
        return $user->isFacilityAdmin();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, ProgressNote $progressNote): bool
    {
        // Only facility admin can restore notes
        return $user->isFacilityAdmin();
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, ProgressNote $progressNote): bool
    {
        // Never allow force delete to protect audit trail
        return false;
    }
}
