<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role_id',
        'full_name',
        'phone_number',
        'staff_id',
        'department',
        'job_title',
        'emergency_contact_name',
        'emergency_contact_phone',
        'user_status',
        'last_login_at',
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
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function notificationRecipients(): HasMany
    {
        return $this->hasMany(NotificationRecipient::class);
    }

    public function createdSafetyDrills(): HasMany
    {
        return $this->hasMany(SafetyDrill::class, 'created_by');
    }

    public function assignedSafetyDrillTasks(): HasMany
    {
        return $this->hasMany(SafetyDrillTask::class, 'assigned_to');
    }

    public function hasPermission(string $permission): bool
    {
        if (! $this->role) {
            return false;
        }
        if ($this->isSuperAdmin()) {
            return true;
        }
        // Preserve legacy installations until their administrator role is
        // migrated to an explicit permission profile.
        if ($this->role->role_name === 'System Administrator' && ! $this->role->permissions()->exists()) {
            return true;
        }

        return $this->role->permissions()->where('name', $permission)->exists();
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->role?->is_super_admin;
    }

    /** @return list<string> */
    public function permissionNames(): array
    {
        $this->loadMissing('role.permissions');
        if (! $this->role) {
            return [];
        }
        if ($this->isSuperAdmin()
            || ($this->role->role_name === 'System Administrator' && $this->role->permissions->isEmpty())) {
            return Permission::query()->orderBy('name')->pluck('name')->all();
        }

        return $this->role->permissions->pluck('name')->sort()->values()->all();
    }
}
