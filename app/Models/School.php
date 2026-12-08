<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One school. Platform-level row: it has no school_id and is never filtered by
 * a tenant scope — it *is* the tenant.
 */
class School extends Model
{
    use SoftDeletes;

    /** Statuses in which the school's data can still be opened. */
    public const USABLE_STATUSES = ['trial', 'active', 'read_only'];

    /**
     * Statuses that still resolve to the school. A suspended school resolves so
     * its members are told it is suspended (403) rather than that it is missing
     * (404); a closed one deliberately does not resolve at all.
     */
    public const RESOLVABLE_STATUSES = ['trial', 'active', 'read_only', 'suspended'];

    protected $guarded = [];

    protected $casts = [
        'settings' => 'array',
        'enabled_modules' => 'array',
        'trial_ends_at' => 'datetime',
    ];

    public function hasModule(string $module): bool
    {
        $modules = $this->enabled_modules;

        if ($modules === null) {
            return true;
        }

        return in_array($module, $modules, true);
    }

    public function setModuleEnabled(string $module, bool $enabled): void
    {
        if (! array_key_exists($module, (array) config('modules.modules', []))) {
            return;
        }

        $modules = $this->moduleList();

        if ($enabled && ! in_array($module, $modules, true)) {
            $modules[] = $module;
        }

        if (! $enabled) {
            $modules = array_values(array_diff($modules, [$module]));
        }

        $all = array_keys((array) config('modules.modules', []));

        $this->update([
            'enabled_modules' => count($modules) === count($all) ? null : $modules,
        ]);
    }

    /** @return list<string> */
    public function moduleList(): array
    {
        if ($this->enabled_modules === null) {
            return array_keys(config('modules.modules', []));
        }

        return array_values($this->enabled_modules);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(SchoolGroup::class, 'group_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(SchoolMembership::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'school_user')
            ->withPivot(['status', 'job_title', 'invited_by', 'joined_at'])
            ->withTimestamps();
    }

    public function scopeUsable($query)
    {
        return $query->whereIn('status', self::USABLE_STATUSES);
    }

    public function isUsable(): bool
    {
        return in_array($this->status, self::USABLE_STATUSES, true);
    }

    public function isResolvable(): bool
    {
        return in_array($this->status, self::RESOLVABLE_STATUSES, true);
    }

    /**
     * The single usable school, if there is exactly one.
     *
     * Drives the transitional single-school behaviour: while an install has one
     * school, requests without a tenant selector keep working. As soon as a
     * second school exists this returns null and resolution fails closed.
     */
    public static function onlyOneUsable(): ?self
    {
        $schools = static::query()->usable()->limit(2)->get();

        return $schools->count() === 1 ? $schools->first() : null;
    }
}
