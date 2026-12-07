<?php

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
     * Every table that belongs to a school.
     *
     * Deliberately absent (platform or global): schools, school_groups,
     * school_user, group_user, users, permissions, roles, model_has_roles,
     * model_has_permissions, role_has_permissions, setting_definitions,
     * rule_metrics, and the framework tables (migrations, cache, cache_locks,
     * jobs, job_batches, failed_jobs, sessions, password_reset_tokens,
     * personal_access_tokens).
     *
     * `login_history` is here but will stay nullable: a failed sign-in happens
     * before any school is known.
     *
     * @var list<string>
     */
    private const TABLES = [
        // Academic structure and people
        'campuses', 'academic_years', 'terms', 'calendar_periods', 'levels',
        'tracks', 'subjects', 'level_subjects', 'classes',
        'class_subject_teachers', 'departments', 'staff', 'guardians', 'students',
        'student_health_records', 'student_guardians', 'student_categories',
        'applications', 'enrollments', 'documents', 'timetable_entries',
        'timetable_exceptions', 'import_batches', 'import_batch_errors',
        'login_history',

        // Attendance
        'attendance_sessions', 'attendance_records', 'attendance_record_history',
        'absence_justifications',

        // Grading, exams and results
        'assessment_types', 'assessments', 'grades', 'grade_history',
        'grade_validation_events', 'grading_scales', 'grading_scale_bands',
        'grading_policies', 'grading_policy_subject_rules', 'term_results',
        'subject_term_results', 'annual_results', 'exam_sessions',
        'exam_schedules', 'exam_candidates', 'exam_invigilators',
        'promotion_rule_sets', 'promotion_rule_set_levels', 'promotion_rules',
        'report_cards', 'report_card_comments',

        // Settings and numbering
        'school_profiles', 'settings', 'number_series', 'number_series_counters',

        // Finance
        'fee_categories', 'fee_structures', 'installment_plans',
        'installment_plan_items', 'discounts', 'student_discounts',
        'fee_generation_runs', 'charges', 'charge_adjustments', 'payments',
        'payment_methods', 'payment_allocations', 'payment_reversals',
        'receipts', 'invoices', 'cash_closings', 'penalty_rules',
        'expense_categories', 'expenses',

        // Governance, compliance and policy
        'governing_bodies', 'governing_members', 'committee_meetings',
        'committee_members', 'committees', 'decision_rights', 'policies',
        'policy_versions', 'compliance_items', 'consents', 'insurance_policies',

        // Student services
        'support_plans', 'support_goals', 'support_accommodations', 'referrals',
        'counselling_sessions', 'immunizations', 'medication_administrations',

        // Discipline
        'discipline_categories', 'discipline_incidents', 'discipline_actions',
        'discipline_appeals',

        // Safety and facilities
        'emergency_plans', 'drills', 'safety_incidents', 'safeguarding_checks',
        'visitors', 'buildings', 'rooms', 'maintenance_tasks',
        'facility_inspections', 'work_orders', 'assets',

        // Activities and assignments
        'activities', 'activity_members', 'activity_events', 'activity_consents',
        'assignments', 'assignment_submissions', 'assignment_submission_files',
        'assignment_attachments',

        // Communications
        'message_templates', 'messages', 'announcements', 'reminder_schedules',
        'reminder_log',

        // Portal, conferences and complaints
        'conference_slots', 'conference_bookings', 'complaints',

        // Strategy and equity
        'strategic_plans', 'strategic_goals', 'goal_progress', 'equity_flags',

        // Audit and temporary access
        'activity_log', 'temporary_role_grants',
    ];

    public function up(): void
    {
        $schoolId = DB::table('schools')->orderBy('id')->value('id');

        if (! $schoolId) {
            throw new RuntimeException(
                'Tenancy expand step needs the school adopted by the phase 0 migration.'
            );
        }

        foreach (self::TABLES as $table) {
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
        foreach (array_reverse(self::TABLES) as $table) {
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
