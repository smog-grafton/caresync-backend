<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class BillableEvent extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'business_id',
        'resident_id',
        'care_plan_id',
        'source_type',
        'source_id',
        'event_number',
        'description',
        'quantity',
        'unit_rate',
        'total_amount',
        'status',
        'rejection_reason',
        'approved_by',
        'approved_at',
        'occurred_at',
        'billing_period_start',
        'billing_period_end',
        'invoice_id',
        'metadata',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_rate' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'occurred_at' => 'datetime',
        'billing_period_start' => 'date',
        'billing_period_end' => 'date',
        'metadata' => 'array',
    ];

    /**
     * Boot method to auto-generate event number
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($event) {
            if (!$event->event_number) {
                $event->event_number = static::generateEventNumber();
            }
        });
    }

    /**
     * Generate unique event number
     */
    public static function generateEventNumber(): string
    {
        $prefix = 'BEV';
        $year = now()->format('Y');
        $month = now()->format('m');
        
        $lastEvent = static::whereYear('created_at', now()->year)
            ->whereMonth('created_at', now()->month)
            ->orderBy('id', 'desc')
            ->first();
        
        $number = $lastEvent ? (int) substr($lastEvent->event_number, -4) + 1 : 1;
        
        return sprintf('%s-%s%s-%04d', $prefix, $year, $month, $number);
    }

    /**
     * Relationships
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    public function carePlan(): BelongsTo
    {
        return $this->belongsTo(CarePlan::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Polymorphic source relationship
     */
    public function source(): MorphTo
    {
        return $this->morphTo('source', 'source_type', 'source_id');
    }

    /**
     * Scopes
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeForResident($query, int $residentId)
    {
        return $query->where('resident_id', $residentId);
    }

    public function scopeForCarePlan($query, int $carePlanId)
    {
        return $query->where('care_plan_id', $carePlanId);
    }

    public function scopeForBusiness($query, int $businessId)
    {
        return $query->where('business_id', $businessId);
    }

    public function scopeNotInvoiced($query)
    {
        return $query->where('status', 'approved')->whereNull('invoice_id');
    }
}
