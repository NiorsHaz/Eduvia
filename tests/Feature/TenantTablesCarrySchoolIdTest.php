<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Guards the hand-maintained tenant table list in the phase 1 expand migration.
 *
 * If a later migration creates a school-owned table and the list is not
 * extended, that table is left without school_id and every scoped query on it
 * will mix schools together. This walks the real schema instead of trusting the
 * list, so the omission fails here rather than in production.
 */
class TenantTablesCarrySchoolIdTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Platform and framework tables: global rows, deliberately never scoped to
     * a school. Everything else in the schema belongs to a school.
     *
     * @var list<string>
     */
    private const PLATFORM_TABLES = [
        // Platform tenancy, accounts and permissions
        'schools', 'school_groups', 'school_user', 'group_user', 'users',
        'permissions', 'roles', 'model_has_roles', 'model_has_permissions',
        'role_has_permissions', 'setting_definitions', 'rule_metrics',
        'platform_audit_logs',

        // Framework
        'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches',
        'failed_jobs', 'sessions', 'password_reset_tokens',
        'personal_access_tokens',
    ];

    public function test_every_tenant_table_carries_school_id(): void
    {
        $tables = collect(Schema::getTableListing())
            ->map(fn (string $table) => Str::afterLast($table, '.'))
            ->reject(fn (string $table) => str_starts_with($table, 'sqlite_'))
            ->unique()
            ->values();

        // Guards against a silently empty walk: if the schema listing stops
        // working, the check below would pass without inspecting anything.
        $unseen = collect(self::PLATFORM_TABLES)
            ->reject(fn (string $table) => $tables->contains($table))
            ->values();

        $this->assertSame(
            [],
            $unseen->all(),
            'Platform tables absent from the schema walk: '.$unseen->implode(', '),
        );

        $missing = $tables
            ->reject(fn (string $table) => in_array($table, self::PLATFORM_TABLES, true))
            ->reject(fn (string $table) => Schema::hasColumn($table, 'school_id'))
            ->sort()
            ->values();

        $this->assertSame(
            [],
            $missing->all(),
            'Tenant tables without school_id: '.$missing->implode(', '),
        );
    }
}
