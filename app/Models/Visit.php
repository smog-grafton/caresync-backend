<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Visit extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'resident_id',
        'visit_date',
        'start_time',
        'end_time',
        'status',
        'notes',
        'completion_notes',
        'evidence',
        'created_by',
        'completed_by',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'start_time' => 'string', // Store as time string (HH:mm:ss)
            'end_time' => 'string', // Store as time string (HH:mm:ss)
            'completed_at' => 'datetime',
            'evidence' => 'array',
        ];
    }

    /**
     * Get the attributes that should be included in the model's array form.
     * This ensures assignedStaff is included in JSON output with camelCase key
     */
    public function toArray()
    {
        $array = parent::toArray();
        
        // Ensure assignedStaff is included with camelCase key
        if ($this->relationLoaded('assignedStaff')) {
            $array['assignedStaff'] = $this->assignedStaff;
        }
        
        return $array;
    }

    /**
     * Get the resident this visit belongs to
     */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /**
     * Get the user who created this visit
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who completed this visit
     */
    public function completedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /**
     * Get all tasks for this visit
     */
    public function visitTasks(): HasMany
    {
        return $this->hasMany(VisitTask::class);
    }

    /**
     * Get all incidents linked to this visit
     */
    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    /**
     * Get medication schedules linked to this visit
     */
    public function medicationSchedules(): HasMany
    {
        return $this->hasMany(MedicationSchedule::class);
    }

    /**
     * Get medication administrations that occurred during this visit
     */
    public function medicationAdministrations(): HasMany
    {
        return $this->hasMany(MedicationAdministration::class);
    }

    /**
     * Get all tasks through visit_tasks pivot
     */
    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'visit_tasks')
            ->withPivot('status', 'notes', 'evidence', 'completed_at', 'completed_by')
            ->withTimestamps();
    }

    /**
     * Get all staff assigned to this visit
     */
    public function assignedStaff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'staff_visit_assignments')
            ->withPivot('role', 'assigned_by', 'assigned_at')
            ->withTimestamps();
    }

    /**
     * Get primary staff member (first assigned staff with primary role)
     */
    public function primaryStaff(): ?User
    {
        return $this->assignedStaff()
            ->wherePivot('role', 'primary')
            ->first();
    }

    /**
     * Check if visit is completed
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Check if visit is overdue (past visit_date and not completed/cancelled)
     */
    public function isOverdue(): bool
    {
        return $this->visit_date < now()->toDateString() 
            && !in_array($this->status, ['completed', 'cancelled']);
    }

    /**
     * Scope for visits assigned to a user
     */
    public function scopeAssignedToUser($query, $userId)
    {
        return $query->whereHas('assignedStaff', function($q) use ($userId) {
            $q->where('users.id', $userId);
        });
    }

    /**
     * Scope for visits on a specific date
     */
    public function scopeOnDate($query, $date)
    {
        return $query->whereDate('visit_date', $date);
    }

    /**
     * Scope for upcoming visits
     */
    public function scopeUpcoming($query)
    {
        return $query->where('visit_date', '>=', now()->toDateString())
            ->whereNotIn('status', ['completed', 'cancelled']);
    }

    /**
     * Scope for completed visits
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }
}
