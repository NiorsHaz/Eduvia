<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('schools', 'enabled_modules')) {
            Schema::table('schools', function (Blueprint $table) {
                $table->json('enabled_modules')->nullable()->after('settings');
            });
        }

        if (! Schema::hasColumn('users', 'is_platform_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_platform_admin')->default(false)->after('status');
            });
        }

        // Backfill enabled_modules from the legacy school_modules table.
        if (Schema::hasTable('school_modules')) {
            $rows = DB::table('school_modules')->where('enabled', true)->get(['school_id', 'module']);
            $grouped = [];
            foreach ($rows as $r) {
                $grouped[$r->school_id][] = $r->module;
            }

            foreach ($grouped as $schoolId => $mods) {
                DB::table('schools')->where('id', $schoolId)->update([
                    'enabled_modules' => json_encode(array_values(array_unique($mods))),
                ]);
            }
        }

        $all = array_keys((array) config('modules.modules', []));
        DB::table('schools')->whereNull('enabled_modules')->update([
            'enabled_modules' => json_encode($all),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('schools', 'enabled_modules')) {
            Schema::table('schools', function (Blueprint $table) {
                $table->dropColumn('enabled_modules');
            });
        }

        if (Schema::hasColumn('users', 'is_platform_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_platform_admin');
            });
        }
    }
};
