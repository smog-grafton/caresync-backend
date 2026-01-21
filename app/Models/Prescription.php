<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Prescription extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'resident_id',
        'medication_id',
        'care_plan_id',
        'prescribed_by',
        'prescribed_by_user_id',
        'dosage',
        'frequency',
        'route',
        'start_date',
        'end_date',
        'instructions',
        'warnings',
        'is_prn',
        'status',
        'created_by',
        'paused_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_prn' => 'boolean',
            'paused_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Get the resident this prescription belongs to
     */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /**
     * Get the medication for this prescription
     */
    public function medication(): BelongsTo
    {
        return $this->belongsTo(Medication::class);
    }

    /**
     * Get the care plan this prescription is linked to (if any)
     */
    public function carePlan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\CarePlan::class);
    }

    /**
     * Get the user who prescribed this (if any)
     */
    public function prescriber(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prescribed_by_user_id');
    }

    /**
     * Get the user who created this prescription
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get all medication schedules for this prescription
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(MedicationSchedule::class);
    }

    /**
     * Get active schedules only
     */
    public function activeSchedules(): HasMany
    {
        return $this->hasMany(MedicationSchedule::class)->where('is_active', true);
    }

    /**
     * Get all administrations for this prescription
     */
    public function administrations(): HasMany
    {
        return $this->hasMany(MedicationAdministration::class);
    }

    /**
     * Check if prescription is currently active
     */
    public function isActive(): bool
    {
        return $this->status === 'active' 
            && $this->start_date <= now()->toDateString()
            && ($this->end_date === null || $this->end_date >= now()->toDateString());
    }
}
