<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncidentTask extends Model
{
    use HasFactory;

    protected $fillable = [
        'incident_id',
        'task_id',
        'task_type',
    ];

    /**
     * Get the incident this task link belongs to
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /**
     * Get the task this link belongs to
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
