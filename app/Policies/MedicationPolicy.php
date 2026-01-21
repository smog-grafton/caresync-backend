<?php

namespace App\Policies;

use App\Models\Medication;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class MedicationPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any medications.
     */
    public function viewAny(User $user): bool
    {
        // All authenticated users can view medication catalog
        return true;
    }

    /**
     * Determine whether the user can view the medication.
     */
    public function view(User $user, Medication $medication): bool
    {
        return true; // Medication catalog is viewable by all
    }

    /**
     * Determine whether the user can create medications.
     */
    public function create(User $user): bool
    {
        // Only admin can create medications in catalog
        return $user->isFacilityAdmin();
    }

    /**
     * Determine whether the user can update the medication.
     */
    public function update(User $user, Medication $medication): bool
    {
        // Only admin can update medications
        return $user->isFacilityAdmin();
    }

    /**
     * Determine whether the user can delete the medication.
     */
    public function delete(User $user, Medication $medication): bool
    {
        // Only admin can delete medications (soft delete)
        return $user->isFacilityAdmin();
    }
}
