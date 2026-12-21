<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
        'language',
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

    /** Classes this person attends as a student. */
    public function labClasses(): BelongsToMany
    {
        return $this->belongsToMany(LabClass::class, 'lab_class_student');
    }

    /** Classes this person teaches. */
    public function taughtClasses(): HasMany
    {
        return $this->hasMany(LabClass::class, 'lecturer_id');
    }

    /** A student only answers for themselves; they see no equipment, values or other people. */
    public function isStudent(): bool
    {
        return $this->role?->role_name === 'Student';
    }

    /** Lab managers and lecturers go to help someone in trouble; students are told to stay out. */
    public function isResponder(): bool
    {
        return $this->hasPermission('alert.acknowledge');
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

    /** The first admin page this user may open, so login never lands on a 403. */
    public function adminHomeRoute(): string
    {
        $pages = [
            'admin.dashboard' => 'dashboard.view',
            'admin.alerts' => 'alert.view',
            'admin.sensor-nodes' => 'sensor.manage',
            'admin.assets' => 'asset.manage',
            'admin.duty-roster' => 'roster.manage',
            'admin.reports' => 'report.export',
            'admin.users' => 'user.manage',
            'admin.activity-log' => 'audit.view',
            'admin.places' => 'settings.manage',
            'admin.my-safety' => 'safety.respond',
        ];
        foreach ($pages as $route => $permission) {
            if ($this->hasPermission($permission)) {
                return $route;
            }
        }

        return 'admin.profile';
    }

    /** Rostering follows the alert.acknowledge permission rather than one role name. */
    public function scopeDutyEligible(Builder $query): Builder
    {
        return $query->where('user_status', 'Active')
            ->whereHas('role', fn (Builder $role) => $role->where(fn (Builder $eligible) => $eligible->where('is_super_admin', true)
                ->orWhereIn('role_name', ['Duty Personnel', 'Lecturer'])
                ->orWhereHas('permissions', fn (Builder $permission) => $permission->where('name', 'alert.acknowledge'))));
    }

    public function isDutyEligible(): bool
    {
        return static::query()->whereKey($this->getKey())->dutyEligible()->exists();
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
