<?php

use App\Support\Tenancy\TenantTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1, expand step: every tenant table gains a nullable `school_id`, and
 * every existing row is backfilled with the one school the install already has.
 *
 * Nothing is constrained yet: the column stays nullable, the old global uniques
 * still exist and no query is scoped. That is deliberate — this migration runs
 * against the live single-school database and must be reversible before the
 * constrain step makes `school_id` NOT NULL.
 *
 * The foreign key is added in the constrain step: SQLite cannot add one to an
 * existing table, and the index is what the scoped queries need.
 */
return new class extends Migration
{
    /**
     * The list of tenant tables lives in App\Support\Tenancy\TenantTables so the
     * expand and constrain steps cannot drift apart. Platform/global tables are
     * deliberately excluded there.
     */
    public function up(): void
    {
        $schoolId = DB::table('schools')->orderBy('id')->value('id');

        if (! $schoolId) {
            throw new RuntimeException(
                'Tenancy expand step needs the school adopted by the phase 0 migration.'
            );
        }

        foreach (TenantTables::all() as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            if (! Schema::hasColumn($table, 'school_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->unsignedBigInteger('school_id')->nullable()->index();
                });
            }

            // Rows written before tenancy all belong to the one existing school.
            DB::table($table)->whereNull('school_id')->update(['school_id' => $schoolId]);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(TenantTables::all()) as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'school_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropIndex(['school_id']);
                $blueprint->dropColumn('school_id');
            });
        }
    }
};
