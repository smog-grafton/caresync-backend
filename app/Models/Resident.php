<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Resident extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'business_id',
        'full_name',
        'date_of_birth',
        'age',
        'gender',
        'phone',
        'email',
        'address',
        'city',
        'state',
        'zip_code',
        'country',
        'nhs_number',
        'internal_id',
        'medical_conditions',
        'allergies',
        'dietary_preferences',
        'mobility_status',
        'cognitive_status',
        'communication_needs',
        'communication_preferences',
        'emergency_contacts',
        'advance_care_plans',
        'risk_flags',
        'notes',
        'photo',
        'is_active',
        'admission_date',
        'discharge_date',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'admission_date' => 'date',
            'discharge_date' => 'date',
            'medical_conditions' => 'array',
            'emergency_contacts' => 'array',
            'advance_care_plans' => 'array',
            'risk_flags' => 'array',
            'is_active' => 'boolean',
            'age' => 'integer',
        ];
    }

    /**
     * Get the business that owns the resident.
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the users (caregivers) assigned to this resident.
     */
    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'resident_user')
            ->withPivot('is_primary', 'assigned_at', 'unassigned_at', 'is_active')
            ->withTimestamps()
            ->wherePivot('is_active', true);
    }

    /**
     * Get all users (including inactive assignments).
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'resident_user')
            ->withPivot('is_primary', 'assigned_at', 'unassigned_at', 'is_active')
            ->withTimestamps();
    }

    /**
     * Calculate age from date of birth.
     */
    public function calculateAge(): ?int
    {
        if (!$this->date_of_birth) {
            return null;
        }
        return $this->date_of_birth->age;
    }

    /**
     * Get primary caregiver.
     */
    public function primaryCaregiver(): ?User
    {
        return $this->assignedUsers()
            ->wherePivot('is_primary', true)
            ->first();
    }

    /**
     * Scope for active residents.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for residents in a business.
     */
    public function scopeForBusiness($query, $businessId)
    {
        return $query->where('business_id', $businessId);
    }

    /**
     * Get all tasks for this resident
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(\App\Models\Task::class);
    }

    /**
     * Get pending tasks for this resident
     */
    public function pendingTasks(): HasMany
    {
        return $this->hasMany(\App\Models\Task::class)->where('status', 'pending');
    }

    /**
     * Get all visits for this resident
     */
    public function visits(): HasMany
    {
        return $this->hasMany(\App\Models\Visit::class);
    }

    /**
     * Get all prescriptions for this resident
     */
    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    /**
     * Get active prescriptions for this resident
     */
    public function activePrescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class)->where('status', 'active');
    }

    /**
     * Get all medication administrations for this resident
     */
    public function medicationAdministrations(): HasMany
    {
        return $this->hasMany(MedicationAdministration::class);
    }

    /**
     * Get upcoming visits for this resident
     */
    public function upcomingVisits(): HasMany
    {
        return $this->hasMany(\App\Models\Visit::class)
            ->where('visit_date', '>=', now()->toDateString())
            ->whereNotIn('status', ['completed', 'cancelled']);
    }

    /**
     * Get all care notes for this resident
     */
    public function careNotes(): HasMany
    {
        return $this->hasMany(\App\Models\CareNote::class);
    }

    /**
     * Get all progress notes for this resident
     */
    public function progressNotes(): HasMany
    {
        return $this->hasMany(\App\Models\ProgressNote::class);
    }

    /**
     * Get all incidents for this resident
     */
    public function incidents(): HasMany
    {
        return $this->hasMany(\App\Models\Incident::class);
    }

    /**
     * Get all handovers for this resident
     */
    public function handovers(): HasMany
    {
        return $this->hasMany(\App\Models\Handover::class);
    }

    /**
     * Get all risk registers for this resident
     */
    public function riskRegisters(): HasMany
    {
        return $this->hasMany(\App\Models\RiskRegister::class);
    }

    /**
     * Get active risk registers only
     */
    public function activeRisks(): HasMany
    {
        return $this->hasMany(\App\Models\RiskRegister::class)->where('active', true);
    }

    /**
     * Get billing preferences for this resident
     */
    public function billingPreference(): HasOne
    {
        return $this->hasOne(ResidentBillingPreference::class);
    }

    /**
     * Get billable events for this resident
     */
    public function billableEvents(): HasMany
    {
        return $this->hasMany(BillableEvent::class);
    }

    /**
     * Get invoices for this resident
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
