<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

class SchoolModule extends Model
{
    use BelongsToSchool;

    protected $fillable = ['module', 'enabled', 'enabled_at'];

    protected $casts = [
        'enabled' => 'boolean',
        'enabled_at' => 'datetime',
    ];

    public static function isEnabled(string $module): bool
    {
        $schoolId = app(TenantContext::class)->id();

        if (! $schoolId) {
            return true;
        }

        $row = static::query()->where('module', $module)->first();

        return $row ? (bool) $row->enabled : true;
    }
}
