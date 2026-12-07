<?php

use App\Support\Tenancy\TenantTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1, constrain step.
 *
 * Runs after the expand migration has backfilled every tenant row. Makes
 * `school_id` NOT NULL, replaces the global business-key uniques with
 * composite per-school ones, fixes the settings scope unique via a generated
 * column, scopes the "one current year" partial index to a school, rebuilds
 * the number_series primary keys and drops the school_profiles singleton.
 *
 * `login_history.school_id` deliberately stays nullable: a failed sign-in can
 * happen before any school is known.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('PRAGMA foreign_keys=OFF');

        // 1. NOT NULL on every tenant table except login_history.
        foreach (TenantTables::all() as $table) {
            if ($table === 'login_history' || ! Schema::hasTable($table)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('school_id')->nullable(false)->change();
            });
        }

        // 2. Composite per-school uniques (business keys only).

        // school_profiles: one profile per school
        Schema::table('school_profiles', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['singleton']);
            $blueprint->dropColumn('singleton');
            $blueprint->unsignedBigInteger('school_id')->nullable(false)->change();
            $blueprint->unique('school_id');
        });

        // campuses
        Schema::table('campuses', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['code']);
            $blueprint->unique(['school_id', 'code']);
        });

        foreach (['levels', 'tracks', 'subjects'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropUnique(['code']);
                $blueprint->unique(['school_id', 'code']);
            });
        }

        // staff
        Schema::table('staff', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['employee_number']);
            $blueprint->dropUnique(['user_id']);
            $blueprint->unique(['school_id', 'employee_number']);
            $blueprint->unique(['school_id', 'user_id']);
        });

        // students
        Schema::table('students', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['student_number']);
            $blueprint->dropUnique(['user_id']);
            $blueprint->unique(['school_id', 'student_number']);
            $blueprint->unique(['school_id', 'user_id']);
        });

        // guardians
        Schema::table('guardians', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['user_id']);
            $blueprint->unique(['school_id', 'user_id']);
        });

        // departments, buildings, academic_years: (campus_id, name) -> (school_id, campus_id, name)
        foreach (['departments', 'buildings', 'academic_years'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropUnique(['campus_id', 'name']);
                $blueprint->unique(['school_id', 'campus_id', 'name']);
            });
        }

        // rooms
        Schema::table('rooms', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['building_id', 'name']);
            $blueprint->unique(['school_id', 'building_id', 'name']);
        });

        // classes
        Schema::table('classes', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['academic_year_id', 'level_id', 'name']);
            $blueprint->unique(['school_id', 'academic_year_id', 'level_id', 'name']);
        });

        // level_subjects
        Schema::table('level_subjects', function (Blueprint $blueprint) {
            $blueprint->dropUnique('uq_level_subject');
            $blueprint->unique(['school_id', 'academic_year_id', 'level_id', 'track_id', 'subject_id'], 'uq_level_subject');
        });

        // academic_years partial index: one current year per school
        DB::statement('DROP INDEX IF EXISTS uq_one_current_year');
        DB::statement('CREATE UNIQUE INDEX uq_one_current_year ON academic_years (school_id) WHERE is_current');

        // grading_scales
        Schema::table('grading_scales', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['name']);
            $blueprint->unique(['school_id', 'name']);
        });

        foreach (['assessment_types', 'student_categories', 'fee_categories', 'discounts', 'penalty_rules', 'payment_methods', 'expense_categories'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropUnique(['code']);
                $blueprint->unique(['school_id', 'code']);
            });
        }

        // invoices
        Schema::table('invoices', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['invoice_number']);
            $blueprint->unique(['school_id', 'invoice_number']);
        });

        // receipts
        Schema::table('receipts', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['receipt_number']);
            $blueprint->unique(['school_id', 'receipt_number']);
        });

        // payments
        Schema::table('payments', function (Blueprint $blueprint) {
            $blueprint->dropUnique('uq_payment_reference');
            $blueprint->unique(['school_id', 'payment_method_id', 'reference'], 'uq_payment_reference');
        });

        // cash_closings
        Schema::table('cash_closings', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['closing_date', 'cashier_user_id']);
            $blueprint->unique(['school_id', 'closing_date', 'cashier_user_id']);
        });

        // settings: generated scope_key + composite unique
        DB::statement("ALTER TABLE settings ADD COLUMN scope_key TEXT GENERATED ALWAYS AS (COALESCE(campus_id, 0) || ':' || COALESCE(academic_year_id, 0) || ':' || COALESCE(level_id, 0)) STORED");
        Schema::table('settings', function (Blueprint $blueprint) {
            $blueprint->dropUnique('uq_setting_scope');
            $blueprint->unique(['school_id', 'key', 'scope_key'], 'uq_setting_scope');
        });

        // governing_bodies, committees, discipline_categories
        foreach (['governing_bodies', 'committees', 'discipline_categories'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropUnique(['name']);
                $blueprint->unique(['school_id', 'name']);
            });
        }

        // decision_rights
        Schema::table('decision_rights', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['area', 'decision']);
            $blueprint->unique(['school_id', 'area', 'decision']);
        });

        // message_templates
        Schema::table('message_templates', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['key', 'channel', 'locale']);
            $blueprint->unique(['school_id', 'key', 'channel', 'locale']);
        });

        // messages
        Schema::table('messages', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['dedupe_key']);
            $blueprint->unique(['school_id', 'dedupe_key']);
        });

        // strategic_plans
        Schema::table('strategic_plans', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['name', 'version']);
            $blueprint->unique(['school_id', 'name', 'version']);
        });

        // assets
        Schema::table('assets', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['tag']);
            $blueprint->unique(['school_id', 'tag']);
        });

        // 3. Rebuild number_series primary key: (school_id, code)
        $this->rebuildNumberSeries();

        DB::statement('PRAGMA foreign_keys=ON');
    }

    public function down(): void
    {
        DB::statement('PRAGMA foreign_keys=OFF');

        // Reverse number_series PK rebuild
        $this->rebuildNumberSeriesOriginal();

        // Reverse composite uniques
        Schema::table('assets', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'tag']);
            $blueprint->unique('tag');
        });

        Schema::table('strategic_plans', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'name', 'version']);
            $blueprint->unique(['name', 'version']);
        });

        Schema::table('messages', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'dedupe_key']);
            $blueprint->unique('dedupe_key');
        });

        Schema::table('message_templates', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'key', 'channel', 'locale']);
            $blueprint->unique(['key', 'channel', 'locale']);
        });

        Schema::table('decision_rights', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'area', 'decision']);
            $blueprint->unique(['area', 'decision']);
        });

        foreach (['governing_bodies', 'committees', 'discipline_categories'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropUnique(['school_id', 'name']);
                $blueprint->unique('name');
            });
        }

        Schema::table('settings', function (Blueprint $blueprint) {
            $blueprint->dropUnique('uq_setting_scope');
            $blueprint->unique(['key', 'campus_id', 'academic_year_id', 'level_id'], 'uq_setting_scope');
        });
        DB::statement('ALTER TABLE settings DROP COLUMN scope_key');

        Schema::table('cash_closings', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'closing_date', 'cashier_user_id']);
            $blueprint->unique(['closing_date', 'cashier_user_id']);
        });

        Schema::table('payments', function (Blueprint $blueprint) {
            $blueprint->dropUnique('uq_payment_reference');
            $blueprint->unique(['payment_method_id', 'reference'], 'uq_payment_reference');
        });

        Schema::table('receipts', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'receipt_number']);
            $blueprint->unique('receipt_number');
        });

        Schema::table('invoices', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'invoice_number']);
            $blueprint->unique('invoice_number');
        });

        foreach (['assessment_types', 'student_categories', 'fee_categories', 'discounts', 'penalty_rules', 'payment_methods', 'expense_categories'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropUnique(['school_id', 'code']);
                $blueprint->unique('code');
            });
        }

        Schema::table('grading_scales', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'name']);
            $blueprint->unique('name');
        });

        DB::statement('DROP INDEX IF EXISTS uq_one_current_year');
        DB::statement('CREATE UNIQUE INDEX uq_one_current_year ON academic_years (is_current) WHERE is_current');

        Schema::table('level_subjects', function (Blueprint $blueprint) {
            $blueprint->dropUnique('uq_level_subject');
            $blueprint->unique(['academic_year_id', 'level_id', 'track_id', 'subject_id'], 'uq_level_subject');
        });

        Schema::table('classes', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'academic_year_id', 'level_id', 'name']);
            $blueprint->unique(['academic_year_id', 'level_id', 'name']);
        });

        Schema::table('rooms', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'building_id', 'name']);
            $blueprint->unique(['building_id', 'name']);
        });

        foreach (['departments', 'buildings', 'academic_years'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropUnique(['school_id', 'campus_id', 'name']);
                $blueprint->unique(['campus_id', 'name']);
            });
        }

        Schema::table('guardians', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'user_id']);
            $blueprint->unique('user_id');
        });

        Schema::table('students', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'student_number']);
            $blueprint->dropUnique(['school_id', 'user_id']);
            $blueprint->unique('student_number');
            $blueprint->unique('user_id');
        });

        Schema::table('staff', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'employee_number']);
            $blueprint->dropUnique(['school_id', 'user_id']);
            $blueprint->unique('employee_number');
            $blueprint->unique('user_id');
        });

        foreach (['levels', 'tracks', 'subjects'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropUnique(['school_id', 'code']);
                $blueprint->unique('code');
            });
        }

        Schema::table('campuses', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id', 'code']);
            $blueprint->unique('code');
        });

        Schema::table('school_profiles', function (Blueprint $blueprint) {
            $blueprint->dropUnique(['school_id']);
            $blueprint->unsignedTinyInteger('singleton')->default(1)->unique();
            $blueprint->unsignedBigInteger('school_id')->nullable()->change();
        });

        // NOT NULL -> nullable
        foreach (TenantTables::all() as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('school_id')->nullable()->change();
            });
        }

        DB::statement('PRAGMA foreign_keys=ON');
    }

    private function rebuildNumberSeries(): void
    {
        Schema::create('number_series_new', function (Blueprint $table) {
            $table->unsignedBigInteger('school_id');
            $table->string('code');
            $table->string('pattern');
            $table->boolean('is_active')->default(true);
            $table->timestamp('updated_at')->useCurrent();
            $table->primary(['school_id', 'code']);
            $table->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
        });

        DB::statement('INSERT INTO number_series_new (school_id, code, pattern, is_active, updated_at) SELECT school_id, code, pattern, is_active, updated_at FROM number_series');

        Schema::drop('number_series');
        Schema::rename('number_series_new', 'number_series');

        // counters
        Schema::create('number_series_counters_new', function (Blueprint $table) {
            $table->unsignedBigInteger('school_id');
            $table->string('series_code');
            $table->string('period_key');
            $table->bigInteger('last_value')->default(0);
            $table->primary(['school_id', 'series_code', 'period_key']);
            $table->foreign(['school_id', 'series_code'])->references(['school_id', 'code'])->on('number_series')->cascadeOnDelete();
        });

        DB::statement('INSERT INTO number_series_counters_new (school_id, series_code, period_key, last_value) SELECT school_id, series_code, period_key, last_value FROM number_series_counters');

        Schema::drop('number_series_counters');
        Schema::rename('number_series_counters_new', 'number_series_counters');
    }

    private function rebuildNumberSeriesOriginal(): void
    {
        Schema::create('number_series_new', function (Blueprint $table) {
            $table->string('code')->primary();
            $table->string('pattern');
            $table->boolean('is_active')->default(true);
            $table->timestamp('updated_at')->useCurrent();
        });

        DB::statement('INSERT INTO number_series_new (code, pattern, is_active, updated_at) SELECT code, pattern, is_active, updated_at FROM number_series');

        Schema::drop('number_series');
        Schema::rename('number_series_new', 'number_series');

        Schema::create('number_series_counters_new', function (Blueprint $table) {
            $table->string('series_code');
            $table->string('period_key');
            $table->bigInteger('last_value')->default(0);
            $table->primary(['series_code', 'period_key']);
            $table->foreign('series_code')->references('code')->on('number_series')->cascadeOnDelete();
        });

        DB::statement('INSERT INTO number_series_counters_new (series_code, period_key, last_value) SELECT series_code, period_key, last_value FROM number_series_counters');

        Schema::drop('number_series_counters');
        Schema::rename('number_series_counters_new', 'number_series_counters');
    }
};
