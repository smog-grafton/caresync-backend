<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Handover extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'resident_id',
        'visit_id',
        'from_staff_id',
        'to_staff_id',
        'business_id',
        'shift_start',
        'shift_end',
        'shift_type',
        'summary_notes',
        'outstanding_medications',
        'outstanding_tasks',
        'open_incidents',
        'high_risk_flags',
        'care_observations',
        'metadata',
        'status',
        'acknowledged_at',
        'acknowledged_by',
        'acknowledgment_notes',
    ];

    protected function casts(): array
    {
        return [
            'shift_start' => 'datetime',
            'shift_end' => 'datetime',
            'outstanding_medications' => 'array',
            'outstanding_tasks' => 'array',
            'open_incidents' => 'array',
            'high_risk_flags' => 'array',
            'care_observations' => 'array',
            'metadata' => 'array',
            'acknowledged_at' => 'datetime',
        ];
    }

    /**
     * Get the resident that the handover is for
     */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /**
     * Get the visit that triggered this handover (optional)
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /**
     * Get the staff member handing over
     */
    public function fromStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_staff_id');
    }

    /**
     * Get the staff member receiving the handover
     */
    public function toStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_staff_id');
    }

    /**
     * Get the staff member who acknowledged the handover
     */
    public function acknowledgedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    /**
     * Get the business this handover belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Scope to filter by resident
     */
    public function scopeForResident($query, int $residentId)
    {
        return $query->where('resident_id', $residentId);
    }

    /**
     * Scope to filter by staff member (either from or to)
     */
    public function scopeForStaff($query, int $staffId)
    {
        return $query->where(function ($q) use ($staffId) {
            $q->where('from_staff_id', $staffId)
              ->orWhere('to_staff_id', $staffId);
        });
    }

    /**
     * Scope to get pending handovers
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope to get handovers within a date range
     */
    public function scopeBetweenDates($query, $startDate, $endDate)
    {
        return $query->whereBetween('shift_start', [$startDate, $endDate]);
    }

    /**
     * Check if handover is acknowledged
     */
    public function isAcknowledged(): bool
    {
        return $this->status === 'acknowledged' || $this->status === 'reviewed';
    }

    /**
     * Acknowledge the handover
     */
    public function acknowledge(int $userId, ?string $notes = null): void
    {
        $this->update([
            'status' => 'acknowledged',
            'acknowledged_at' => now(),
            'acknowledged_by' => $userId,
            'acknowledgment_notes' => $notes,
        ]);
    }
}
