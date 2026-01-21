<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Get the roles that belong to the user.
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    /**
     * Get the businesses that the user belongs to.
     */
    public function businesses(): BelongsToMany
    {
        return $this->belongsToMany(Business::class)
            ->withPivot('is_active', 'joined_at')
            ->withTimestamps();
    }

    /**
     * Check if user has a specific role.
     */
    public function hasRole(string $roleSlug): bool
    {
        return $this->roles()->where('slug', $roleSlug)->exists();
    }

    /**
     * Get primary role (first role or default).
     */
    public function getPrimaryRoleAttribute(): ?Role
    {
        return $this->roles()->first();
    }

    /**
     * Get role slug for compatibility (returns primary role slug).
     * This accessor allows policies to check $user->role instead of relationships.
     */
    public function getRoleAttribute(): ?string
    {
        // Check if roles are already loaded
        if ($this->relationLoaded('roles')) {
            $primaryRole = $this->roles->first();
        } else {
            // Query if not loaded
            $primaryRole = $this->roles()->first();
        }
        return $primaryRole ? $primaryRole->slug : null;
    }

    /**
     * Check if user is facility admin.
     */
    public function isFacilityAdmin(): bool
    {
        return $this->hasRole('facility_admin');
    }

    /**
     * Get the staff profile for this user.
     */
    public function staffProfile()
    {
        return $this->hasOne(\App\Models\StaffProfile::class);
    }

    /**
     * Get the skills for this user.
     */
    public function skills()
    {
        return $this->hasMany(\App\Models\StaffSkill::class);
    }

    /**
     * Get the certifications for this user.
     */
    public function certifications()
    {
        return $this->hasMany(\App\Models\StaffCertification::class);
    }

    /**
     * Get the availability for this user.
     */
    public function availabilities()
    {
        return $this->hasMany(\App\Models\StaffAvailability::class);
    }

    /**
     * Get the schedules for this user.
     */
    public function schedules()
    {
        return $this->hasMany(\App\Models\StaffSchedule::class);
    }

    /**
     * Get residents assigned to this user.
     */
    public function assignedResidents()
    {
        return $this->belongsToMany(\App\Models\Resident::class, 'resident_user')
            ->withPivot('is_primary', 'assigned_at', 'unassigned_at', 'is_active')
            ->withTimestamps()
            ->wherePivot('is_active', true);
    }

    /**
     * Get care plans created by this user
     */
    public function createdCarePlans(): HasMany
    {
        return $this->hasMany(\App\Models\CarePlan::class, 'created_by');
    }

    /**
     * Get care plan reviews performed by this user
     */
    public function carePlanReviews(): HasMany
    {
        return $this->hasMany(\App\Models\CarePlanReview::class, 'reviewed_by');
    }

    /**
     * Get tasks assigned to this user
     */
    public function assignedTasks(): HasMany
    {
        return $this->hasMany(\App\Models\Task::class, 'assigned_user_id');
    }

    /**
     * Get tasks created by this user
     */
    public function createdTasks(): HasMany
    {
        return $this->hasMany(\App\Models\Task::class, 'created_by');
    }

    /**
     * Get task logs created by this user
     */
    public function taskLogs(): HasMany
    {
        return $this->hasMany(\App\Models\TaskLog::class);
    }

    /**
     * Get visits assigned to this user
     */
    public function assignedVisits(): BelongsToMany
    {
        return $this->belongsToMany(\App\Models\Visit::class, 'staff_visit_assignments')
            ->withPivot('role', 'assigned_by', 'assigned_at')
            ->withTimestamps();
    }

    /**
     * Get visits created by this user
     */
    public function createdVisits(): HasMany
    {
        return $this->hasMany(\App\Models\Visit::class, 'created_by');
    }

    /**
     * Get visits completed by this user
     */
    public function completedVisits(): HasMany
    {
        return $this->hasMany(\App\Models\Visit::class, 'completed_by');
    }

    /**
     * Get notifications for this user
     */
    public function notifications(): HasMany
    {
        return $this->hasMany(\App\Models\UserNotification::class);
    }
}
