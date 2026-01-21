<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarePlanReview extends Model
{
    use HasFactory;

    protected $fillable = [
        'care_plan_id',
        'reviewed_by',
        'review_notes',
        'review_date',
        'outcome',
        'next_review_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'review_date' => 'date',
            'next_review_date' => 'date',
            'outcome' => 'array',
        ];
    }

    /**
     * Get the care plan this review belongs to
     */
    public function carePlan(): BelongsTo
    {
        return $this->belongsTo(CarePlan::class);
    }

    /**
     * Get the user who performed the review
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
