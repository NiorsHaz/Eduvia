<?php

namespace App\Support\Tenancy;

/**
 * The tables that belong to a school: every row carries a `school_id`.
 *
 * Kept in one place so the expand and constrain migrations cannot drift apart.
 * The structural test (`TenantTablesCarrySchoolIdTest`) walks the real schema
 * and fails if any non-platform table is missing the column.
 */
final class TenantTables
{
    /** @return list<string> */
    public static function all(): array
    {
        return [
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
    }
}
