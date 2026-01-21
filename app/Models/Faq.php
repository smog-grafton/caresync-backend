<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Faq extends Model
{
    use HasFactory;

    protected $fillable = [
        'question',
        'answer',
        'category',
        'role_visibility',
        'created_by',
        'order',
        'is_active',
    ];

    protected $casts = [
        'role_visibility' => 'array',
        'is_active' => 'boolean',
        'order' => 'integer',
    ];

    /**
     * Get the user who created this FAQ.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Check if FAQ is visible to a specific role.
     */
    public function isVisibleToRole(?string $role): bool
    {
        if (!$this->is_active) {
            return false;
        }

        $visibility = $this->role_visibility ?? ['all'];
        
        // If 'all' is in visibility, everyone can see it
        if (in_array('all', $visibility)) {
            return true;
        }

        // Check if role is in visibility array
        return $role && in_array($role, $visibility);
    }

    /**
     * Scope to filter FAQs by role visibility.
     */
    public function scopeVisibleToRole($query, ?string $role)
    {
        return $query->where('is_active', true)
            ->where(function ($q) use ($role) {
                $q->whereJsonContains('role_visibility', 'all')
                  ->orWhere(function ($subQ) use ($role) {
                      if ($role) {
                          $subQ->whereJsonContains('role_visibility', $role);
                      }
                  });
            });
    }
}
