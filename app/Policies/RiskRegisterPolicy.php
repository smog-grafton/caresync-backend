<?php

namespace App\Policies;

use App\Models\User;
use App\Models\RiskRegister;

class RiskRegisterPolicy
{
    /**
     * Determine whether the user can view any risk registers.
     */
    public function viewAny(User $user): bool
    {
        // All authenticated users can view risk registers (filtered by business/assignment in controller)
        return true;
    }

    /**
     * Determine whether the user can view the risk register.
     */
    public function view(User $user, RiskRegister $riskRegister): bool
    {
        // Admins and supervisors can view all risks in their business
        if ($user->isFacilityAdmin() || $user->hasRole('supervisor')) {
            return true;
        }

        // Clinical staff can view all risks for residents in their business
        if (in_array($user->role, ['nurse', 'doctor'])) {
            return true;
        }

        // Staff can view risks for residents they're assigned to
        $resident = $riskRegister->resident;
        if ($resident) {
            return $resident->assignedUsers()->where('users.id', $user->id)->exists();
        }

        return false;
    }

    /**
     * Determine whether the user can create risk registers.
     */
    public function create(User $user): bool
    {
        // Clinical staff, supervisors, and admins can create risk registers
        $role = $user->role; // Uses getRoleAttribute() accessor
        return in_array($role, ['facility_admin', 'supervisor', 'nurse', 'doctor']);
    }

    /**
     * Determine whether the user can update the risk register.
     */
    public function update(User $user, RiskRegister $riskRegister): bool
    {
        // Admins and supervisors can update any risk register
        if ($user->isFacilityAdmin() || $user->hasRole('supervisor')) {
            return true;
        }

        // Clinical staff can update risk registers they created
        if (in_array($user->role, ['nurse', 'doctor']) && $riskRegister->created_by === $user->id) {
            return true;
        }

        // Clinical staff can update any active risk for residents in their business
        if (in_array($user->role, ['nurse', 'doctor']) && $riskRegister->active) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can review the risk register.
     */
    public function review(User $user, RiskRegister $riskRegister): bool
    {
        // Clinical staff, supervisors, and admins can review risks
        return in_array($user->role, ['facility_admin', 'supervisor', 'nurse', 'doctor']);
    }

    /**
     * Determine whether the user can resolve the risk register.
     */
    public function resolve(User $user, RiskRegister $riskRegister): bool
    {
        // Supervisors and admins can resolve risks
        if ($user->isFacilityAdmin() || $user->hasRole('supervisor')) {
            return true;
        }

        // Clinical staff can resolve risks they created
        if (in_array($user->role, ['nurse', 'doctor']) && $riskRegister->created_by === $user->id) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can delete the risk register.
     */
    public function delete(User $user, RiskRegister $riskRegister): bool
    {
        // Only admins can delete risk registers (soft delete for audit trail)
        if ($user->isFacilityAdmin()) {
            return true;
        }

        // Clinical staff can delete risks they created if not yet reviewed
        if (in_array($user->role, ['nurse', 'doctor']) && 
            $riskRegister->created_by === $user->id && 
            !$riskRegister->last_reviewed_at) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can restore the risk register.
     */
    public function restore(User $user, RiskRegister $riskRegister): bool
    {
        return $user->isFacilityAdmin();
    }

    /**
     * Determine whether the user can permanently delete the risk register.
     */
    public function forceDelete(User $user, RiskRegister $riskRegister): bool
    {
        // No one can force delete (audit requirement)
        return false;
    }
}
