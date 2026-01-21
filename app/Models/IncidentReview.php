<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class IncidentReview extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'incident_id',
        'reviewed_by_user_id',
        'actions_taken',
        'lessons_learned',
        'external_reported',
        'external_reporting_body',
        'signed_off_at',
        'recommendations',
        'requires_care_plan_update',
    ];

    protected function casts(): array
    {
        return [
            'external_reported' => 'boolean',
            'signed_off_at' => 'datetime',
            'recommendations' => 'array',
            'requires_care_plan_update' => 'boolean',
        ];
    }

    /**
     * Get the incident this review belongs to
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /**
     * Get the user who reviewed this incident
     */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
