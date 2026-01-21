<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskRegister extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'resident_id',
        'created_by',
        'business_id',
        'risk_type',
        'severity',
        'title',
        'description',
        'mitigation_plan',
        'triggers',
        'interventions',
        'active',
        'identified_date',
        'review_date',
        'resolved_date',
        'reviewed_by',
        'last_reviewed_at',
        'review_notes',
        'linked_incidents',
        'linked_medications',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'identified_date' => 'date',
            'review_date' => 'date',
            'resolved_date' => 'date',
            'last_reviewed_at' => 'datetime',
            'linked_incidents' => 'array',
            'linked_medications' => 'array',
            'metadata' => 'array',
        ];
    }

    /**
     * Get the resident that this risk is for
     */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /**
     * Get the user who created this risk
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last reviewed this risk
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Get the business this risk belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Scope to get active risks only
     */
    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    /**
     * Scope to filter by resident
     */
    public function scopeForResident($query, int $residentId)
    {
        return $query->where('resident_id', $residentId);
    }

    /**
     * Scope to filter by severity
     */
    public function scopeBySeverity($query, string $severity)
    {
        return $query->where('severity', $severity);
    }

    /**
     * Scope to get high and critical risks
     */
    public function scopeHighPriority($query)
    {
        return $query->whereIn('severity', ['high', 'critical']);
    }

    /**
     * Scope to get risks needing review
     */
    public function scopeNeedsReview($query)
    {
        return $query->where('active', true)
                     ->where(function ($q) {
                         $q->whereNull('review_date')
                           ->orWhere('review_date', '<=', now());
                     });
    }

    /**
     * Scope to filter by risk type
     */
    public function scopeByType($query, string $riskType)
    {
        return $query->where('risk_type', $riskType);
    }

    /**
     * Mark risk as resolved
     */
    public function resolve(): void
    {
        $this->update([
            'active' => false,
            'resolved_date' => now(),
        ]);
    }

    /**
     * Review the risk
     */
    public function review(int $reviewerId, ?string $notes = null, ?string $newSeverity = null): void
    {
        $updateData = [
            'reviewed_by' => $reviewerId,
            'last_reviewed_at' => now(),
            'review_notes' => $notes,
            'review_date' => now()->addDays(30), // Next review in 30 days
        ];

        if ($newSeverity) {
            $updateData['severity'] = $newSeverity;
        }

        $this->update($updateData);
    }

    /**
     * Check if risk is overdue for review
     */
    public function isOverdueForReview(): bool
    {
        return $this->active && 
               $this->review_date && 
               $this->review_date->isPast();
    }

    /**
     * Get severity color for UI
     */
    public function getSeverityColorAttribute(): string
    {
        return match($this->severity) {
            'critical' => 'error',
            'high' => 'warning',
            'medium' => 'info',
            'low' => 'success',
            default => 'default',
        };
    }
}
