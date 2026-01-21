<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CarePlanBillingRule extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'care_plan_id',
        'billing_model',
        'base_monthly_fee',
        'base_weekly_fee',
        'visit_rate',
        'task_rate',
        'incident_rate',
        'medication_rate',
        'billing_cycle',
        'auto_generate',
        'bill_visits',
        'bill_tasks',
        'bill_incidents',
        'bill_medications',
        'incident_billing_trigger',
        'custom_rules',
        'is_active',
    ];

    protected $casts = [
        'base_monthly_fee' => 'decimal:2',
        'base_weekly_fee' => 'decimal:2',
        'visit_rate' => 'decimal:2',
        'task_rate' => 'decimal:2',
        'incident_rate' => 'decimal:2',
        'medication_rate' => 'decimal:2',
        'auto_generate' => 'boolean',
        'bill_visits' => 'boolean',
        'bill_tasks' => 'boolean',
        'bill_incidents' => 'boolean',
        'bill_medications' => 'boolean',
        'is_active' => 'boolean',
        'custom_rules' => 'array',
    ];

    /**
     * Relationships
     */
    public function carePlan(): BelongsTo
    {
        return $this->belongsTo(CarePlan::class);
    }

    /**
     * Check if a source type should be billed
     */
    public function shouldBill(string $sourceType): bool
    {
        if (!$this->is_active) {
            return false;
        }

        return match($sourceType) {
            'visit' => $this->bill_visits,
            'task' => $this->bill_tasks,
            'incident' => $this->bill_incidents,
            'medication' => $this->bill_medications,
            default => false,
        };
    }

    /**
     * Get rate for a source type
     */
    public function getRate(string $sourceType): float
    {
        return match($sourceType) {
            'visit' => (float) $this->visit_rate,
            'task' => (float) $this->task_rate,
            'incident' => (float) $this->incident_rate,
            'medication' => (float) $this->medication_rate,
            default => 0.0,
        };
    }
}
