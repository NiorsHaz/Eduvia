<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'must_change_password' => 'boolean',
        'password' => 'hashed',
    ];

    public function staff(): HasOne
    {
        return $this->hasOne(Staff::class);
    }

    public function guardian(): HasOne
    {
        return $this->hasOne(Guardian::class);
    }

    public function loginHistory(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    /** Every school this account belongs to, in any membership status. */
    public function schools(): BelongsToMany
    {
        return $this->belongsToMany(School::class, 'school_user')
            ->withPivot(['status', 'job_title', 'invited_by', 'joined_at'])
            ->withTimestamps();
    }

    /** The schools this account may actually open. */
    public function activeSchools(): BelongsToMany
    {
        return $this->belongsToMany(School::class, 'school_user')
            ->wherePivot('status', 'active')
            ->whereIn('schools.status', School::USABLE_STATUSES)
            ->withPivot(['job_title', 'joined_at'])
            ->withTimestamps();
    }

    public function schoolMemberships(): HasMany
    {
        return $this->hasMany(SchoolMembership::class);
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(SchoolGroup::class, 'group_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    /** Platform staff (the support/admin role) work across schools. */
    public function isPlatformAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    public function activeTemporaryRoles()
    {
        return TemporaryRoleGrant::query()
            ->where('user_id', $this->id)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where('expires_at', '>', now())
            ->pluck('role_name');
    }
}
