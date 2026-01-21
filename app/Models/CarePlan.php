<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CarePlan extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'resident_id',
        'template_id',
        'title',
        'description',
        'goals',
        'interventions',
        'frequency',
        'responsible_roles',
        'review_date',
        'next_review_date',
        'status',
        'started_at',
        'ended_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'goals' => 'array',
            'interventions' => 'array',
            'frequency' => 'array',
            'responsible_roles' => 'array',
            'review_date' => 'date',
            'next_review_date' => 'date',
            'started_at' => 'date',
            'ended_at' => 'date',
        ];
    }

    /**
     * Get the resident this care plan belongs to
     */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /**
     * Get the template this care plan is based on (if any)
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(CarePlanTemplate::class, 'template_id');
    }

    /**
     * Get the user who created this care plan
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this care plan
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get all reviews for this care plan
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(CarePlanReview::class);
    }

    /**
     * Get all tasks linked to this care plan
     */
    public function carePlanTasks(): HasMany
    {
        return $this->hasMany(CarePlanTask::class);
    }

    /**
     * Get the latest review
     */
    public function latestReview()
    {
        return $this->hasOne(CarePlanReview::class)->latestOfMany();
    }

    /**
     * Get tasks generated from this care plan
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'care_plan_id');
    }

    /**
     * Get billing rules for this care plan
     */
    public function billingRule(): HasOne
    {
        return $this->hasOne(CarePlanBillingRule::class);
    }

    /**
     * Get billable events for this care plan
     */
    public function billableEvents(): HasMany
    {
        return $this->hasMany(BillableEvent::class);
    }
}
