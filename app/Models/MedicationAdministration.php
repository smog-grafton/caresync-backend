<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MedicationAdministration extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'medication_schedule_id',
        'prescription_id',
        'resident_id',
        'visit_id',
        'task_id',
        'administered_by',
        'supervised_by',
        'scheduled_time',
        'administered_at',
        'dosage_given',
        'status',
        'refusal_reason',
        'reason_for_variance',
        'clinical_notes',
        'evidence',
        'is_late',
        'minutes_late',
        'is_early',
        'requires_incident',
        'incident_id',
        'is_immutable',
        'override_reason',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_time' => 'datetime',
            'administered_at' => 'datetime',
            'evidence' => 'array',
            'is_late' => 'boolean',
            'is_early' => 'boolean',
            'requires_incident' => 'boolean',
            'is_immutable' => 'boolean',
        ];
    }

    /**
     * Get the medication schedule this administration is for
     */
    public function medicationSchedule(): BelongsTo
    {
        return $this->belongsTo(MedicationSchedule::class);
    }

    /**
     * Get the prescription this administration is for
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * Get the resident this administration is for
     */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /**
     * Get the visit this administration occurred during (if any)
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /**
     * Get the task this administration is linked to (if any)
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * Get the staff member who administered
     */
    public function administeredByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administered_by');
    }

    /**
     * Get the supervisor who approved override (if any)
     */
    public function supervisedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervised_by');
    }

    /**
     * Get the incident linked to this administration (if any)
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /**
     * Get all evidence for this administration
     */
    public function evidenceFiles(): HasMany
    {
        return $this->hasMany(MedicationEvidence::class, 'medication_administration_id');
    }

    /**
     * Check if administration is immutable (locked)
     */
    public function isLocked(): bool
    {
        return $this->is_immutable;
    }

    /**
     * Mark as immutable (lock record)
     */
    public function lock(): void
    {
        $this->update(['is_immutable' => true]);
    }

    /**
     * Calculate if administration was late
     */
    public function calculateLatency(): void
    {
        if ($this->administered_at && $this->scheduled_time) {
            $scheduled = $this->scheduled_time;
            $administered = $this->administered_at;
            
            $diffMinutes = $administered->diffInMinutes($scheduled, false);
            
            if ($diffMinutes > 15) { // More than 15 minutes late
                $this->is_late = true;
                $this->minutes_late = $diffMinutes;
            } elseif ($diffMinutes < -15) { // More than 15 minutes early
                $this->is_early = true;
            }
        }
    }
}
