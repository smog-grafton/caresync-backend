<?php

namespace App\Policies;

use App\Models\MedicationAdministration;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class MedicationAdministrationPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any administrations.
     */
    public function viewAny(User $user): bool
    {
        return true; // All authenticated users can view (filtered by business/resident)
    }

    /**
     * Determine whether the user can view the administration.
     */
    public function view(User $user, MedicationAdministration $administration): bool
    {
        // Admin can view all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor can view for their business
        if ($user->hasRole('supervisor')) {
            $businessId = $user->businesses()->first()?->id;
            return $administration->resident->business_id === $businessId;
        }

        // Staff can view if assigned to resident or if they administered it
        $assignedResidents = $user->assignedResidents()->pluck('residents.id')->toArray();
        return in_array($administration->resident_id, $assignedResidents) 
            || $administration->administered_by === $user->id;
    }

    /**
     * Determine whether the user can create administrations.
     */
    public function create(User $user): bool
    {
        // Staff (nurse, caregiver) can administer medications
        return $user->hasRole('nurse') || $user->hasRole('caregiver') || $user->isFacilityAdmin() || $user->hasRole('supervisor');
    }

    /**
     * Determine whether the user can update the administration.
     */
    public function update(User $user, MedicationAdministration $administration): bool
    {
        // If immutable, only supervisor/admin can override
        if ($administration->is_immutable) {
            return $user->isFacilityAdmin() || $user->hasRole('supervisor');
        }

        // Staff can update if they administered it (within time window)
        if ($administration->administered_by === $user->id) {
            // Allow updates within 1 hour of administration
            $timeDiff = now()->diffInMinutes($administration->created_at);
            return $timeDiff <= 60;
        }

        // Supervisor and admin can always update
        return $user->isFacilityAdmin() || $user->hasRole('supervisor');
    }

    /**
     * Determine whether the user can delete the administration.
     */
    public function delete(User $user, MedicationAdministration $administration): bool
    {
        // Only admin can delete (soft delete) - should rarely happen
        return $user->isFacilityAdmin();
    }

    /**
     * Determine whether the user can override immutable record.
     */
    public function override(User $user, MedicationAdministration $administration): bool
    {
        // Only supervisor and admin can override
        return $user->isFacilityAdmin() || $user->hasRole('supervisor');
    }
}
