<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MedicationSchedule extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'prescription_id',
        'scheduled_time',
        'days_of_week',
        'visit_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_time' => 'string', // Store as time string (HH:mm:ss)
            'days_of_week' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the prescription this schedule belongs to
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * Get the visit this schedule is linked to (if any)
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /**
     * Get all administrations for this schedule
     */
    public function administrations(): HasMany
    {
        return $this->hasMany(MedicationAdministration::class);
    }

    /**
     * Check if schedule applies to a specific day
     */
    public function appliesToDay(string $dayName): bool
    {
        if ($this->days_of_week === null || empty($this->days_of_week)) {
            return true; // Daily schedule
        }
        
        return in_array($dayName, $this->days_of_week);
    }
}
