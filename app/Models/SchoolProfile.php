<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Scopes\SchoolScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * The school's own identity. A single row: everything printed (receipts, report
 * cards, sidebar, login screen) reads it instead of hardcoding a name.
 */
class SchoolProfile extends Model
{
    use BelongsToSchool;

    protected $fillable = [
        'legal_name',
        'short_name',
        'school_type',
        'education_levels',
        'languages',
        'currency',
        'timezone',
        'founded_on',
        'legal_identifier',
        'address',
        'phone',
        'email',
        'website',
        'logo_path',
        'mission',
        'updated_by',
    ];

    protected $casts = [
        // Serialised as a plain date: an ISO timestamp would shift a day in UTC.
        'founded_on' => 'date:Y-m-d',
    ];

    protected $appends = [
        'display_name',
    ];

    public static function currentSchoolId(): ?int
    {
        try {
            $id = app(TenantContext::class)->id();
        } catch (\Throwable $e) {
            $id = null;
        }

        return $id ?: School::query()->value('id');
    }

    public static function current(): ?self
    {
        $id = static::currentSchoolId();

        if ($id) {
            return static::query()->withoutGlobalScope(SchoolScope::class)
                ->where('school_id', $id)->first();
        }

        return static::query()->withoutGlobalScopes()->first();
    }

    public static function currentOrCreate(): self
    {
        $existing = static::current();

        if ($existing) {
            return $existing;
        }

        return static::create([
            'legal_name' => config('school.name'),
            'short_name' => config('school.name'),
            'school_type' => 'private',
            'currency' => config('school.currency'),
            'timezone' => config('school.timezone'),
            'address' => config('school.address'),
            'phone' => config('school.phone'),
            'email' => config('school.email'),
        ]);
    }

    /**
     * Name and logo only — the one identity payload safe to expose before sign-in.
     *
     * @return array{name:string, logo_path:?string}
     */
    public static function identity(): array
    {
        $profile = static::current();

        return [
            'name' => $profile?->display_name ?: (string) config('school.name'),
            'logo_path' => $profile?->logo_path,
        ];
    }

    public function getDisplayNameAttribute(): string
    {
        return (string) ($this->short_name ?: $this->legal_name);
    }
}
