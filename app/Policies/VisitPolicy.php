<?php

namespace App\Policies;

use App\Models\Visit;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class VisitPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any visits.
     */
    public function viewAny(User $user): bool
    {
        // All authenticated users can view visits (filtering is done in controller)
        return true;
    }

    /**
     * Determine whether the user can view the visit.
     */
    public function view(User $user, Visit $visit): bool
    {
        // Admin can view all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor can view team visits
        if ($user->hasRole('supervisor')) {
            $businessId = $user->businesses()->first()?->id;
            return $visit->resident->business_id === $businessId;
        }

        // Staff can view if assigned to them
        return $visit->assignedStaff()->where('users.id', $user->id)->exists();
    }

    /**
     * Determine whether the user can create visits.
     */
    public function create(User $user): bool
    {
        // Only admin and supervisor can create visits
        return $user->isFacilityAdmin() || $user->hasRole('supervisor');
    }

    /**
     * Determine whether the user can update the visit.
     */
    public function update(User $user, Visit $visit): bool
    {
        // Admin can update all
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Supervisor can update visits in their business
        if ($user->hasRole('supervisor')) {
            $businessId = $user->businesses()->first()?->id;
            return $visit->resident->business_id === $businessId;
        }

        // Staff can only update status and completion for assigned visits
        return $visit->assignedStaff()->where('users.id', $user->id)->exists();
    }

    /**
     * Determine whether the user can delete the visit.
     */
    public function delete(User $user, Visit $visit): bool
    {
        // Only admin can delete visits
        return $user->isFacilityAdmin();
    }

    /**
     * Determine whether the user can assign staff to visit.
     */
    public function assignStaff(User $user, Visit $visit): bool
    {
        // Admin and supervisor can assign staff
        return $user->isFacilityAdmin() || $user->hasRole('supervisor');
    }

    /**
     * Determine whether the user can complete the visit.
     */
    public function complete(User $user, Visit $visit): bool
    {
        // Staff assigned to visit can complete it
        if ($visit->assignedStaff()->where('users.id', $user->id)->exists()) {
            return true;
        }

        // Admin and supervisor can complete any visit
        return $user->isFacilityAdmin() || $user->hasRole('supervisor');
    }
}
