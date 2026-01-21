<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Handover;

class HandoverPolicy
{
    /**
     * Determine whether the user can view any handovers.
     */
    public function viewAny(User $user): bool
    {
        // All authenticated users can view handovers (filtered by business/assignment in controller)
        return true;
    }

    /**
     * Determine whether the user can view the handover.
     */
    public function view(User $user, Handover $handover): bool
    {
        // Admins and supervisors can view all handovers in their business
        if ($user->isFacilityAdmin() || $user->hasRole('supervisor')) {
            return true;
        }

        // Staff can view handovers they're involved in (from or to them)
        if ($handover->from_staff_id === $user->id || $handover->to_staff_id === $user->id) {
            return true;
        }

        // Staff can view handovers for residents they're assigned to
        $resident = $handover->resident;
        if ($resident) {
            return $resident->assignedUsers()->where('users.id', $user->id)->exists();
        }

        return false;
    }

    /**
     * Determine whether the user can create handovers.
     */
    public function create(User $user): bool
    {
        // All staff members can create handovers
        $role = $user->role; // Uses getRoleAttribute() accessor
        return in_array($role, ['facility_admin', 'supervisor', 'nurse', 'doctor', 'caregiver']);
    }

    /**
     * Determine whether the user can update the handover.
     */
    public function update(User $user, Handover $handover): bool
    {
        // Admins and supervisors can update any handover in their business
        if ($user->isFacilityAdmin() || $user->hasRole('supervisor')) {
            return true;
        }

        // Staff can update their own handovers if not yet acknowledged
        if ($handover->from_staff_id === $user->id && $handover->status === 'pending') {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can acknowledge the handover.
     */
    public function acknowledge(User $user, Handover $handover): bool
    {
        // Admins and supervisors can acknowledge any handover
        if ($user->isFacilityAdmin() || $user->hasRole('supervisor')) {
            return true;
        }

        // The recipient staff member can acknowledge
        if ($handover->to_staff_id === $user->id && $handover->status === 'pending') {
            return true;
        }

        // Any staff member assigned to the resident can acknowledge if to_staff is not set
        if (!$handover->to_staff_id && $handover->status === 'pending') {
            $resident = $handover->resident;
            if ($resident) {
                return $resident->assignedUsers()->where('users.id', $user->id)->exists();
            }
        }

        return false;
    }

    /**
     * Determine whether the user can delete the handover.
     */
    public function delete(User $user, Handover $handover): bool
    {
        // Only admins can delete handovers (soft delete for audit trail)
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Staff can delete their own handovers if not yet acknowledged
        if ($handover->from_staff_id === $user->id && $handover->status === 'pending') {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can restore the handover.
     */
    public function restore(User $user, Handover $handover): bool
    {
        return $user->isFacilityAdmin();
    }

    /**
     * Determine whether the user can permanently delete the handover.
     */
    public function forceDelete(User $user, Handover $handover): bool
    {
        // No one can force delete (audit requirement)
        return false;
    }
}
