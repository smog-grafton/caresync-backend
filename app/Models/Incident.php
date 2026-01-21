<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Incident extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'resident_id',
        'visit_id',
        'reported_by_user_id',
        'type',
        'severity',
        'status',
        'description',
        'occurred_at',
        'location',
        'observed',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'observed' => 'boolean',
            'metadata' => 'array',
        ];
    }

    /**
     * Get the resident this incident belongs to
     */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /**
     * Get the visit this incident is linked to (if any)
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /**
     * Get medication administrations linked to this incident
     */
    public function medicationAdministrations(): HasMany
    {
        return $this->hasMany(MedicationAdministration::class);
    }

    /**
     * Get the user who reported this incident
     */
    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_user_id');
    }

    /**
     * Get all reviews for this incident
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(IncidentReview::class);
    }

    /**
     * Get the latest review for this incident
     */
    public function latestReview(): HasOne
    {
        return $this->hasOne(IncidentReview::class)->latestOfMany();
    }

    /**
     * Get all evidence for this incident
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(IncidentEvidence::class);
    }

    /**
     * Get all tasks linked to this incident
     */
    public function incidentTasks(): HasMany
    {
        return $this->hasMany(IncidentTask::class);
    }

    /**
     * Get all tasks through incident_tasks pivot
     */
    public function tasks()
    {
        return $this->belongsToMany(Task::class, 'incident_tasks')
            ->withPivot('task_type')
            ->withTimestamps();
    }

    /**
     * Scope for filtering by status
     */
    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope for filtering by severity
     */
    public function scopeBySeverity($query, string $severity)
    {
        return $query->where('severity', $severity);
    }

    /**
     * Scope for filtering by type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope for filtering by resident
     */
    public function scopeForResident($query, int $residentId)
    {
        return $query->where('resident_id', $residentId);
    }
}
