<?php

namespace Database\Seeders;

use App\Models\Staff;
use App\Models\User;
use Database\Seeders\Concerns\GuardsDemoData;
use Database\Seeders\Concerns\ResolvesTenantSchool;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo compliance data: a policy manual with one policy already at v2, a
 * calendar with an overdue item and one due in 20 days, insurance (one expired)
 * and consents. Safe to run on an existing database.
 */
class ComplianceSeeder extends Seeder
{
    use GuardsDemoData;
    use ResolvesTenantSchool;

    public function run(): void
    {
        $this->guardDemoData();

        $schoolId = $this->tenantSchoolId();

        if (DB::table('policies')->exists()) {
            return;
        }
        $staff = Staff::pluck('id', 'employee_number');
        $director = User::where('email', 'admin@school.mg')->value('id');
        $now = now();
        $today = today();

        $rules = DB::table('policies')->insertGetId([
            'school_id' => $schoolId,
            'title' => 'Règlement intérieur des élèves',
            'category' => 'academic',
            'owner_staff_id' => $staff['EMP-002'] ?? null,
            'approved_on' => '2026-09-05',
            'review_due_on' => '2027-09-05',
            'status' => 'active',
            'current_version' => 2,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('policy_versions')->insert([
            ['school_id' => $schoolId,
                'policy_id' => $rules, 'version' => 1, 'summary' => 'Version initiale approuvée par le conseil.', 'approved_by' => $director, 'approved_on' => '2024-09-02', 'created_at' => $now, 'updated_at' => $now],
            ['school_id' => $schoolId,
                'policy_id' => $rules, 'version' => 2, 'summary' => 'Ajout des règles sur le téléphone portable et les retards.', 'approved_by' => $director, 'approved_on' => '2026-09-05', 'created_at' => $now, 'updated_at' => $now],
        ]);

        $safeguarding = DB::table('policies')->insertGetId([
            'school_id' => $schoolId,
            'title' => 'Politique de protection de l’enfance',
            'category' => 'safety',
            'owner_staff_id' => $staff['EMP-001'] ?? null,
            'approved_on' => '2026-09-01',
            'review_due_on' => $today->copy()->addDays(45)->toDateString(),
            'status' => 'active',
            'current_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('policy_versions')->insert([
            ['school_id' => $schoolId,
                'policy_id' => $safeguarding, 'version' => 1, 'summary' => 'Procédure de signalement et référent désigné.', 'approved_by' => $director, 'approved_on' => '2026-09-01', 'created_at' => $now, 'updated_at' => $now],
        ]);

        $finance = DB::table('policies')->insertGetId([
            'school_id' => $schoolId,
            'title' => 'Manuel de procédures financières',
            'category' => 'finance',
            'owner_staff_id' => $staff['EMP-006'] ?? null,
            'approved_on' => '2025-09-01',
            'review_due_on' => $today->copy()->addDays(20)->toDateString(),
            'status' => 'under_review',
            'current_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('policy_versions')->insert([
            ['school_id' => $schoolId,
                'policy_id' => $finance, 'version' => 1, 'summary' => 'Séparation des rôles encaissement / vérification.', 'approved_by' => $director, 'approved_on' => '2025-09-01', 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('policies')->insert([
            'school_id' => $schoolId,
            'title' => 'Politique de protection des données',
            'category' => 'data',
            'owner_staff_id' => null,
            'approved_on' => null,
            'review_due_on' => null,
            'status' => 'draft',
            'current_version' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('compliance_items')->insert([
            ['school_id' => $schoolId, 'title' => 'Renouvellement de l’agrément d’établissement', 'authority' => 'Ministère de l’Éducation nationale', 'due_on' => $today->copy()->addDays(20)->toDateString(), 'recurrence' => 'annual', 'owner_staff_id' => $staff['EMP-001'] ?? null, 'status' => 'pending', 'completed_on' => null, 'notes' => 'Dossier à déposer avec le rapport pédagogique.', 'created_at' => $now],
            ['school_id' => $schoolId, 'title' => 'Inspection sanitaire annuelle', 'authority' => 'Ministère de la Santé', 'due_on' => $today->copy()->subDays(6)->toDateString(), 'recurrence' => 'annual', 'owner_staff_id' => $staff['EMP-006'] ?? null, 'status' => 'pending', 'completed_on' => null, 'notes' => 'Relancer le service d’hygiène.', 'created_at' => $now],
            ['school_id' => $schoolId, 'title' => 'Assemblée générale des parents', 'authority' => null, 'due_on' => $today->copy()->addDays(60)->toDateString(), 'recurrence' => 'annual', 'owner_staff_id' => $staff['EMP-001'] ?? null, 'status' => 'pending', 'completed_on' => null, 'notes' => null, 'created_at' => $now],
            ['school_id' => $schoolId, 'title' => 'Mise à jour du registre du personnel', 'authority' => 'Inspection du travail', 'due_on' => $today->copy()->addDays(120)->toDateString(), 'recurrence' => 'quarterly', 'owner_staff_id' => $staff['EMP-006'] ?? null, 'status' => 'pending', 'completed_on' => null, 'notes' => null, 'created_at' => $now],
            ['school_id' => $schoolId, 'title' => 'Déclaration fiscale annuelle', 'authority' => 'Direction des impôts', 'due_on' => $today->copy()->subDays(40)->toDateString(), 'recurrence' => 'annual', 'owner_staff_id' => $staff['EMP-006'] ?? null, 'status' => 'done', 'completed_on' => $today->copy()->subDays(38)->toDateString(), 'notes' => 'Accusé de réception classé.', 'created_at' => $now],
        ]);

        DB::table('insurance_policies')->insert([
            ['school_id' => $schoolId,
                'type' => 'liability', 'provider' => 'Aro Assurances', 'cover_amount' => 500000000, 'expires_on' => $today->copy()->addDays(240)->toDateString(), 'notes' => 'Responsabilité civile de l’établissement.', 'is_active' => true, 'created_at' => $now],
            ['school_id' => $schoolId,
                'type' => 'accident', 'provider' => 'Ny Havana', 'cover_amount' => 200000000, 'expires_on' => $today->copy()->subDays(12)->toDateString(), 'notes' => 'À renouveler avant la rentrée.', 'is_active' => true, 'created_at' => $now],
            ['school_id' => $schoolId,
                'type' => 'property', 'provider' => 'Aro Assurances', 'cover_amount' => 800000000, 'expires_on' => $today->copy()->addDays(600)->toDateString(), 'notes' => 'Bâtiments et matériel informatique.', 'is_active' => true, 'created_at' => $now],
        ]);

        $studentIds = DB::table('students')->where('school_id', $schoolId)->orderBy('id')->limit(3)->pluck('id');
        $guardianId = DB::table('guardians')->where('school_id', $schoolId)->orderBy('id')->value('id');

        foreach ($studentIds as $index => $studentId) {
            DB::table('consents')->insert([
                ['school_id' => $schoolId, 'student_id' => $studentId, 'purpose' => 'photo', 'granted_by_guardian_id' => $guardianId, 'granted_at' => $today->copy()->subDays(30)->toDateString(), 'withdrawn_at' => null, 'created_at' => $now],
                ['school_id' => $schoolId, 'student_id' => $studentId, 'purpose' => 'trip', 'granted_by_guardian_id' => $guardianId, 'granted_at' => $today->copy()->subDays(20)->toDateString(), 'withdrawn_at' => $index === 2 ? $today->copy()->subDays(2)->toDateString() : null, 'created_at' => $now],
            ]);
        }
    }
}
