<?php

namespace Database\Seeders;

use App\Models\Staff;
use App\Models\User;
use Database\Seeders\Concerns\GuardsDemoData;
use Database\Seeders\Concerns\ResolvesTenantSchool;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo student-services data: plans of four types (one review overdue, one due
 * inside the 14-day reminder window), goals, accommodations a teacher may see,
 * counselling sessions, referrals and health entries. Safe to run twice.
 */
class StudentServicesSeeder extends Seeder
{
    use GuardsDemoData;
    use ResolvesTenantSchool;

    public function run(): void
    {
        $this->guardDemoData();

        $schoolId = $this->tenantSchoolId();

        if (DB::table('support_plans')->exists()) {
            return;
        }

        $students = DB::table('students')->where('school_id', $schoolId)->orderBy('id')->limit(4)->pluck('id')->values();
        if ($students->count() < 3) {
            return;
        }

        $staff = Staff::query()->pluck('id', 'employee_number');
        $admin = User::where('email', 'admin@school.mg')->value('id');
        $counsellor = $staff['EMP-004'] ?? $staff->first();
        $now = now();
        $today = today();

        $plans = [
            [
                'student_id' => $students[0],
                'type' => 'iep',
                'status' => 'active',
                'started_on' => $today->copy()->subDays(120)->toDateString(),
                'review_on' => $today->copy()->addDays(9)->toDateString(),
                'owner_staff_id' => $counsellor,
                'confidential_notes' => 'Dyslexie diagnostiquée en 2025. Éviter la lecture à voix haute devant la classe.',
            ],
            [
                'student_id' => $students[1],
                'type' => 'language',
                'status' => 'active',
                'started_on' => $today->copy()->subDays(60)->toDateString(),
                'review_on' => $today->copy()->addDays(40)->toDateString(),
                'owner_staff_id' => $staff['EMP-002'] ?? $counsellor,
                'confidential_notes' => 'Français langue seconde : vocabulaire technique à simplifier en sciences.',
            ],
            [
                'student_id' => $students[2],
                'type' => 'counselling',
                'status' => 'under_review',
                'started_on' => $today->copy()->subDays(200)->toDateString(),
                'review_on' => $today->copy()->subDays(4)->toDateString(),
                'owner_staff_id' => $counsellor,
                'confidential_notes' => 'Suivi après un deuil familial. Point mensuel avec la famille.',
            ],
            [
                'student_id' => $students[3] ?? $students[0],
                'type' => 'gifted',
                'status' => 'active',
                'started_on' => $today->copy()->subDays(30)->toDateString(),
                'review_on' => null,
                'owner_staff_id' => $staff['EMP-003'] ?? null,
                'confidential_notes' => null,
            ],
        ];

        $created = [];
        foreach ($plans as $plan) {
            $data = $plan + ['school_id' => $schoolId, 'created_by' => $admin, 'created_at' => $now, 'updated_at' => $now];
            $created[] = DB::table('support_plans')->insertGetId($data);
        }

        DB::table('support_goals')->insert([
            ['school_id' => $schoolId, 'support_plan_id' => $created[0], 'description' => 'Lire un texte de 300 mots avec moins de 5 erreurs', 'target' => '5 erreurs max', 'progress' => 60, 'reviewed_on' => $today->copy()->subDays(20)->toDateString(), 'created_at' => $now, 'updated_at' => $now],
            ['school_id' => $schoolId, 'support_plan_id' => $created[0], 'description' => 'Utiliser la synthèse vocale en classe', 'target' => 'Toutes les matières', 'progress' => 80, 'reviewed_on' => $today->copy()->subDays(20)->toDateString(), 'created_at' => $now, 'updated_at' => $now],
            ['school_id' => $schoolId, 'support_plan_id' => $created[1], 'description' => 'Comprendre les consignes écrites sans aide', 'target' => '4 devoirs sur 5', 'progress' => 35, 'reviewed_on' => null, 'created_at' => $now, 'updated_at' => $now],
            ['school_id' => $schoolId, 'support_plan_id' => $created[2], 'description' => 'Reprendre une scolarité complète', 'target' => 'Assiduité > 90 %', 'progress' => 45, 'reviewed_on' => $today->copy()->subDays(30)->toDateString(), 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('support_accommodations')->insert([
            ['school_id' => $schoolId, 'support_plan_id' => $created[0], 'type' => 'extended_time', 'applies_to' => 'exams', 'note' => null, 'created_at' => $now, 'updated_at' => $now],
            ['school_id' => $schoolId, 'support_plan_id' => $created[0], 'type' => 'reader', 'applies_to' => 'both', 'note' => 'Secrétaire lit les consignes', 'created_at' => $now, 'updated_at' => $now],
            ['school_id' => $schoolId, 'support_plan_id' => $created[1], 'type' => 'modified_material', 'applies_to' => 'classwork', 'note' => 'Lexique bilingue autorisé', 'created_at' => $now, 'updated_at' => $now],
            ['school_id' => $schoolId, 'support_plan_id' => $created[2], 'type' => 'rest_breaks', 'applies_to' => 'both', 'note' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('counselling_sessions')->insert([
            ['school_id' => $schoolId, 'student_id' => $students[2], 'counsellor_staff_id' => $counsellor, 'held_at' => $today->copy()->subDays(12)->toDateString(), 'topic' => 'Reprise du rythme scolaire', 'confidential_summary' => 'Sommeil irrégulier signalé ; relance du suivi médical.', 'follow_up_on' => $today->copy()->addDays(3)->toDateString(), 'created_by' => $admin, 'created_at' => $now, 'updated_at' => $now],
            ['school_id' => $schoolId, 'student_id' => $students[0], 'counsellor_staff_id' => $counsellor, 'held_at' => $today->copy()->subDays(25)->toDateString(), 'topic' => 'Aménagement des évaluations', 'confidential_summary' => 'Accord sur le tiers-temps et la synthèse vocale.', 'follow_up_on' => null, 'created_by' => $admin, 'created_at' => $now, 'updated_at' => $now],
            ['school_id' => $schoolId, 'student_id' => $students[1], 'counsellor_staff_id' => $counsellor, 'held_at' => $today->copy()->subDays(5)->toDateString(), 'topic' => 'Accueil en langue française', 'confidential_summary' => null, 'follow_up_on' => $today->copy()->addDays(20)->toDateString(), 'created_by' => $admin, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('referrals')->insert([
            ['school_id' => $schoolId, 'student_id' => $students[2], 'service' => 'psychology', 'external_contact' => 'CMP Ambatobe — Dr Rabe', 'referred_on' => $today->copy()->subDays(18)->toDateString(), 'status' => 'in_progress', 'outcome' => null, 'closed_on' => null, 'created_by' => $admin, 'created_at' => $now, 'updated_at' => $now],
            ['school_id' => $schoolId, 'student_id' => $students[1], 'service' => 'speech', 'external_contact' => 'Cabinet Ortho Analakely', 'referred_on' => $today->copy()->subDays(70)->toDateString(), 'status' => 'closed', 'outcome' => 'Bilan réalisé, aucune prise en charge nécessaire.', 'closed_on' => $today->copy()->subDays(45)->toDateString(), 'created_by' => $admin, 'created_at' => $now, 'updated_at' => $now],
            ['school_id' => $schoolId, 'student_id' => $students[0], 'service' => 'social_work', 'external_contact' => null, 'referred_on' => $today->copy()->subDays(8)->toDateString(), 'status' => 'open', 'outcome' => null, 'closed_on' => null, 'created_by' => $admin, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('immunizations')->insert([
            ['school_id' => $schoolId, 'student_id' => $students[0], 'vaccine' => 'DTC', 'dose' => 'Rappel', 'administered_on' => $today->copy()->subDays(400)->toDateString(), 'provider' => 'Centre de santé Isotry', 'recorded_by' => $admin, 'created_at' => $now],
            ['school_id' => $schoolId, 'student_id' => $students[1], 'vaccine' => 'ROR', 'dose' => '2e dose', 'administered_on' => $today->copy()->subDays(900)->toDateString(), 'provider' => 'Centre de santé Isotry', 'recorded_by' => $admin, 'created_at' => $now],
            ['school_id' => $schoolId, 'student_id' => $students[2], 'vaccine' => 'Hépatite B', 'dose' => '1re dose', 'administered_on' => $today->copy()->subDays(120)->toDateString(), 'provider' => 'Clinique Espace Médical', 'recorded_by' => $admin, 'created_at' => $now],
        ]);

        DB::table('medication_administrations')->insert([
            ['school_id' => $schoolId, 'student_id' => $students[0], 'medication' => 'Paracétamol', 'dose' => '500 mg', 'given_at' => $today->copy()->subDays(2)->setTime(10, 15), 'given_by' => $admin, 'notes' => 'Maux de tête signalés en cours de mathématiques.', 'created_at' => $now],
            ['school_id' => $schoolId, 'student_id' => $students[2], 'medication' => 'Ventoline', 'dose' => '2 bouffées', 'given_at' => $today->copy()->subDays(6)->setTime(14, 40), 'given_by' => $admin, 'notes' => 'Crise légère pendant le sport.', 'created_at' => $now],
        ]);
    }
}
