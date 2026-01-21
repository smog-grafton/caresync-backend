<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CarePlanTemplate extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'business_id',
        'name',
        'description',
        'fields_schema',
        'default_goals',
        'default_interventions',
        'default_frequency',
        'default_responsible_roles',
        'created_by',
        'is_active',
        'is_system',
    ];

    protected function casts(): array
    {
        return [
            'fields_schema' => 'array',
            'default_goals' => 'array',
            'default_interventions' => 'array',
            'default_frequency' => 'array',
            'default_responsible_roles' => 'array',
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /**
     * Get the business that owns the template
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the user who created the template
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get all care plans using this template
     */
    public function carePlans(): HasMany
    {
        return $this->hasMany(CarePlan::class, 'template_id');
    }
}
