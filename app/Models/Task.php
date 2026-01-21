<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'resident_id',
        'care_plan_id',
        'title',
        'description',
        'assigned_user_id',
        'assigned_role',
        'due_date',
        'priority',
        'status',
        'proof',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'datetime',
            'proof' => 'array',
        ];
    }

    /**
     * Get the resident this task belongs to
     */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /**
     * Get the care plan this task is linked to (if any)
     */
    public function carePlan(): BelongsTo
    {
        return $this->belongsTo(CarePlan::class);
    }

    /**
     * Get the user assigned to this task
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * Get the user who created this task
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get all logs for this task
     */
    public function logs(): HasMany
    {
        return $this->hasMany(TaskLog::class);
    }

    /**
     * Get care plan task link
     */
    public function carePlanTask(): HasMany
    {
        return $this->hasMany(CarePlanTask::class, 'task_id');
    }

    /**
     * Check if task is overdue
     */
    public function isOverdue(): bool
    {
        return $this->due_date < now() && !in_array($this->status, ['completed', 'missed']);
    }

    /**
     * Scope for tasks assigned to a user
     */
    public function scopeAssignedToUser($query, $userId)
    {
        return $query->where('assigned_user_id', $userId);
    }

    /**
     * Scope for tasks assigned to a role
     */
    public function scopeAssignedToRole($query, $role)
    {
        return $query->where('assigned_role', $role);
    }

    /**
     * Scope for pending tasks
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for overdue tasks
     */
    public function scopeOverdue($query)
    {
        return $query->where('due_date', '<', now())
            ->whereNotIn('status', ['completed', 'missed']);
    }

    /**
     * Get all visits this task is linked to
     */
    public function visits(): BelongsToMany
    {
        return $this->belongsToMany(\App\Models\Visit::class, 'visit_tasks')
            ->withPivot('status', 'notes', 'evidence', 'completed_at', 'completed_by')
            ->withTimestamps();
    }

    /**
     * Get visit task pivot records
     */
    public function visitTasks(): HasMany
    {
        return $this->hasMany(\App\Models\VisitTask::class);
    }

    /**
     * Get the medication administration linked to this task (if any)
     */
    public function medicationAdministration(): HasOne
    {
        return $this->hasOne(MedicationAdministration::class);
    }
}
