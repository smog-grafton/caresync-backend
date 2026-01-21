<?php

namespace App\Policies;

use App\Models\Prescription;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PrescriptionPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any prescriptions.
     */
    public function viewAny(User $user): bool
    {
        return true; // All authenticated users can view prescriptions (filtered by business/resident)
    }

    /**
     * Determine whether the user can view the prescription.
     */
    public function view(User $user, Prescription $prescription): bool
    {
        // Admin can view all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor can view prescriptions for their business
        if ($user->hasRole('supervisor')) {
            $businessId = $user->businesses()->first()?->id;
            return $prescription->resident->business_id === $businessId;
        }

        // Staff can view if assigned to the resident
        $assignedResidents = $user->assignedResidents()->pluck('residents.id')->toArray();
        return !empty($assignedResidents) && in_array($prescription->resident_id, $assignedResidents);
    }

    /**
     * Determine whether the user can create prescriptions.
     */
    public function create(User $user): bool
    {
        // Admin and supervisor can create prescriptions
        return $user->isFacilityAdmin() || $user->hasRole('supervisor');
    }

    /**
     * Determine whether the user can update the prescription.
     */
    public function update(User $user, Prescription $prescription): bool
    {
        // Admin can update any
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor can update prescriptions for their business
        if ($user->hasRole('supervisor')) {
            $businessId = $user->businesses()->first()?->id;
            return $prescription->resident->business_id === $businessId;
        }

        return false;
    }

    /**
     * Determine whether the user can delete the prescription.
     */
    public function delete(User $user, Prescription $prescription): bool
    {
        // Only admin can delete prescriptions
        return $user->isFacilityAdmin();
    }

    /**
     * Determine whether the user can pause/resume prescriptions.
     */
    public function pause(User $user, Prescription $prescription): bool
    {
        return $this->update($user, $prescription);
    }
}
