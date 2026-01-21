<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CareNote extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'resident_id',
        'visit_id',
        'staff_id',
        'mood',
        'condition_summary',
        'tasks_completed',
        'observations',
        'risks_noted',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'tasks_completed' => 'array',
            'metadata' => 'array',
        ];
    }

    /**
     * Get the resident this care note belongs to
     */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /**
     * Get the visit this care note is linked to (if any)
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /**
     * Get the staff member who created this care note
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }
}
