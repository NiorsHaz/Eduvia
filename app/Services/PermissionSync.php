<?php

namespace App\Services;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSync
{
    /**
     * Every permission the application knows about.
     *
     * @return list<string>
     */
    public static function permissions(): array
    {
        return [
            'dashboard.view',
            'students.view', 'students.manage', 'students.medical',
            'guardians.view', 'guardians.manage',
            'staff.view', 'staff.manage',
            'academics.view', 'academics.manage',
            'timetable.view', 'timetable.manage',
            'attendance.view', 'attendance.manage',
            'grading.view', 'grading.entry', 'grading.manage', 'grading.validate',
            'results.view', 'results.manage',
            'finance.view', 'finance.manage', 'finance.approve',
            'settings.view', 'settings.manage',
            'governance.view', 'governance.manage',
            'compliance.view', 'compliance.manage',
            'support.view', 'support.manage', 'support.confidential',
            'discipline.view', 'discipline.manage', 'discipline.appeal',
            'safety.view', 'safety.manage', 'safety.safeguarding',
            'facilities.view', 'facilities.manage',
            'activities.view', 'activities.manage',
            'comms.view', 'comms.send', 'announcements.manage',
            'conferences.manage', 'complaints.manage',
            'strategy.view', 'strategy.manage',
            'equity.view', 'equity.manage',
            'users.manage', 'audit.view',
            'portal.view',
        ];
    }

    /**
     * Role -> permission matrix.
     *
     * @return array<string, list<string>>
     */
    public static function matrix(): array
    {
        $all = self::permissions();

        return [
            'super_admin' => $all,
            // The director runs the school, including staff login accounts.
            'director' => $all,
            'academic_director' => [
                'dashboard.view', 'students.view', 'students.manage', 'guardians.view', 'staff.view',
                'academics.view', 'academics.manage', 'timetable.view', 'timetable.manage',
                'attendance.view', 'attendance.manage', 'grading.view', 'grading.manage', 'grading.validate',
                'results.view', 'results.manage', 'finance.view', 'settings.view', 'audit.view',
                'governance.view', 'compliance.view', 'activities.view', 'activities.manage',
                'support.view', 'support.manage', 'support.confidential',
                'discipline.view', 'discipline.manage', 'discipline.appeal',
                'safety.view', 'safety.manage', 'safety.safeguarding',
                'comms.view',
                'conferences.manage', 'complaints.manage',
                'strategy.view', 'strategy.manage',
                'equity.view', 'equity.manage',
            ],
            'admin_staff' => [
                'dashboard.view', 'students.view', 'students.manage', 'students.medical',
                'guardians.view', 'guardians.manage', 'staff.view', 'academics.view', 'academics.manage',
                'timetable.view', 'attendance.view', 'attendance.manage', 'grading.view', 'results.view',
                'finance.view', 'settings.view', 'compliance.view', 'support.view',
                'discipline.view', 'discipline.manage',
                'safety.view', 'safety.manage',
                'facilities.view', 'facilities.manage',
                'activities.view', 'activities.manage',
                'comms.view', 'comms.send', 'announcements.manage',
                'conferences.manage', 'complaints.manage',
            ],
            'finance' => [
                'dashboard.view', 'students.view', 'guardians.view', 'academics.view',
                'finance.view', 'finance.manage', 'finance.approve', 'audit.view',
                'comms.view', 'comms.send',
            ],
            'teacher' => [
                'dashboard.view', 'students.view', 'academics.view', 'timetable.view',
                'attendance.view', 'attendance.manage', 'grading.view', 'grading.entry', 'results.view',
            ],
            'class_supervisor' => [
                'dashboard.view', 'students.view', 'academics.view', 'timetable.view',
                'attendance.view', 'attendance.manage', 'grading.view', 'results.view',
                'discipline.view',
            ],
            // A dean runs behaviour and due process; no finance, no gradebook.
            'dean' => [
                'dashboard.view', 'students.view', 'students.manage', 'guardians.view', 'staff.view',
                'academics.view', 'timetable.view', 'attendance.view', 'attendance.manage',
                'discipline.view', 'discipline.manage', 'discipline.appeal', 'audit.view',
                'comms.view', 'comms.send',
                'complaints.manage',
            ],
            // The safeguarding lead owns the check file and reads incident detail.
            'safeguarding_lead' => [
                'dashboard.view', 'students.view', 'staff.view',
                'safety.view', 'safety.manage', 'safety.safeguarding', 'audit.view',
            ],
            // A counsellor works with support plans, not with the gradebook.
            'counsellor' => [
                'dashboard.view', 'students.view', 'guardians.view', 'staff.view', 'attendance.view',
                'support.view', 'support.manage', 'support.confidential',
            ],
            'guardian' => ['portal.view'],
            'student' => ['portal.view'],
        ];
    }

    /**
     * Idempotently create every permission and sync the role matrix.
     */
    public static function sync(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::permissions() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::matrix() as $roleName => $rolePermissions) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($rolePermissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
