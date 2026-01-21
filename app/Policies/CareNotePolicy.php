<?php

namespace App\Policies;

use App\Models\CareNote;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class CareNotePolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        // All authenticated users can access the index endpoint,
        // filtering is applied in the controller based on role and assignments.
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, CareNote $careNote): bool
    {
        // Admin can view all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor, nurse, doctor can view all notes for residents in their business
        if ($user->hasRole('supervisor') || $user->hasRole('nurse') || $user->hasRole('doctor')) {
            $businessId = $user->businesses()->first()?->id;

            return $businessId && $careNote->resident && $careNote->resident->business_id == $businessId;
        }

        // Staff/caregiver can view their own notes or notes for residents they are assigned to
        return $careNote->staff_id === $user->id
            || $user->assignedResidents()->where('residents.id', $careNote->resident_id)->exists();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        // Any authenticated staff member can create care notes,
        // business and resident access is validated in the controller.
        return true;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, CareNote $careNote): bool
    {
        // Admin can update all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor, nurse, doctor can update notes in their business
        if ($user->hasRole('supervisor') || $user->hasRole('nurse') || $user->hasRole('doctor')) {
            $businessId = $user->businesses()->first()?->id;

            return $businessId && $careNote->resident && $careNote->resident->business_id == $businessId;
        }

        // Frontline staff should not silently edit historical notes
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, CareNote $careNote): bool
    {
        // Only facility admin can soft-delete notes (for audit visibility)
        return $user->isFacilityAdmin();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, CareNote $careNote): bool
    {
        // Only facility admin can restore notes
        return $user->isFacilityAdmin();
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, CareNote $careNote): bool
    {
        // Never allow force delete to protect audit trail
        return false;
    }
}
