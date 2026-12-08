<?php

namespace Database\Seeders;

use App\Models\Staff;
use Database\Seeders\Concerns\GuardsDemoData;
use Database\Seeders\Concerns\ResolvesTenantSchool;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo governance: one board with five members, two committees with meetings,
 * and the decision-rights matrix. Safe to run on an existing database.
 */
class GovernanceSeeder extends Seeder
{
    use GuardsDemoData;
    use ResolvesTenantSchool;

    public function run(): void
    {
        $this->guardDemoData();

        $schoolId = $this->tenantSchoolId();

        if (DB::table('governing_bodies')->exists()) {
            return;
        }

        $staff = Staff::pluck('id', 'employee_number');
        $now = now();

        $board = DB::table('governing_bodies')->insertGetId([
            'school_id' => $schoolId,
            'name' => 'Conseil d’administration',
            'type' => 'board',
            'term_length_years' => 3,
            'bylaws' => 'Le conseil approuve le budget, le projet éducatif et les nominations de direction. Il se réunit trois fois par an et ses décisions sont consignées au procès-verbal.',
            'is_active' => true,
            'created_at' => $now,
        ]);

        DB::table('governing_members')->insert([
            ['school_id' => $schoolId,
                'body_id' => $board, 'staff_id' => $staff['EMP-001'] ?? null, 'full_name' => null, 'role' => 'chair', 'term_start' => '2024-09-01', 'term_end' => '2027-08-31', 'is_voting' => true, 'created_at' => $now],
            ['school_id' => $schoolId,
                'body_id' => $board, 'staff_id' => $staff['EMP-002'] ?? null, 'full_name' => null, 'role' => 'vice', 'term_start' => '2024-09-01', 'term_end' => '2027-08-31', 'is_voting' => true, 'created_at' => $now],
            ['school_id' => $schoolId,
                'body_id' => $board, 'staff_id' => $staff['EMP-006'] ?? null, 'full_name' => null, 'role' => 'secretary', 'term_start' => '2024-09-01', 'term_end' => '2027-08-31', 'is_voting' => false, 'created_at' => $now],
            ['school_id' => $schoolId,
                'body_id' => $board, 'staff_id' => null, 'full_name' => 'M. Raveloson Honoré', 'role' => 'member', 'term_start' => '2025-09-01', 'term_end' => '2028-08-31', 'is_voting' => true, 'created_at' => $now],
            ['school_id' => $schoolId,
                'body_id' => $board, 'staff_id' => null, 'full_name' => 'Mme Raharisoa Lalao', 'role' => 'member', 'term_start' => '2025-09-01', 'term_end' => '2028-08-31', 'is_voting' => false, 'created_at' => $now],
        ]);

        $teaching = DB::table('committees')->insertGetId([
            'school_id' => $schoolId,
            'name' => 'Commission pédagogique',
            'purpose' => 'Suivre les progressions, les résultats et les plans de soutien.',
            'owner_staff_id' => $staff['EMP-002'] ?? null,
            'is_active' => true,
            'created_at' => $now,
        ]);

        $safety = DB::table('committees')->insertGetId([
            'school_id' => $schoolId,
            'name' => 'Commission hygiène et sécurité',
            'purpose' => 'Prévenir les risques, organiser les exercices d’évacuation et suivre les incidents.',
            'owner_staff_id' => $staff['EMP-005'] ?? null,
            'is_active' => true,
            'created_at' => $now,
        ]);

        DB::table('committee_members')->insert([
            ['school_id' => $schoolId, 'committee_id' => $teaching, 'staff_id' => $staff['EMP-002'] ?? null, 'role' => 'chair', 'created_at' => $now],
            ['school_id' => $schoolId, 'committee_id' => $teaching, 'staff_id' => $staff['EMP-003'] ?? null, 'role' => 'member', 'created_at' => $now],
            ['school_id' => $schoolId, 'committee_id' => $teaching, 'staff_id' => $staff['EMP-004'] ?? null, 'role' => 'member', 'created_at' => $now],
            ['school_id' => $schoolId, 'committee_id' => $safety, 'staff_id' => $staff['EMP-005'] ?? null, 'role' => 'chair', 'created_at' => $now],
            ['school_id' => $schoolId, 'committee_id' => $safety, 'staff_id' => $staff['EMP-006'] ?? null, 'role' => 'secretary', 'created_at' => $now],
        ]);

        DB::table('committee_meetings')->insert([
            [
                'school_id' => $schoolId,
                'committee_id' => $teaching, 'held_at' => '2026-09-18',
                'agenda' => 'Validation des progressions annuelles. Organisation des évaluations du premier trimestre.',
                'minutes' => 'Les progressions sont validées pour les quatre niveaux. Deux évaluations communes sont retenues par trimestre. Un plan de soutien en mathématiques est demandé pour les élèves sous 8/20.',
                'created_at' => $now,
            ],
            [
                'school_id' => $schoolId,
                'committee_id' => $teaching, 'held_at' => '2026-11-06',
                'agenda' => 'Résultats du premier trimestre. Plan de soutien et remédiation.',
                'minutes' => 'Le taux de réussite progresse de 4 points. Le soutien en mathématiques démarre le 16 novembre, deux séances hebdomadaires. Bilan au prochain conseil de classe.',
                'created_at' => $now,
            ],
            [
                'school_id' => $schoolId,
                'committee_id' => $safety, 'held_at' => '2026-10-02',
                'agenda' => 'Exercice d’évacuation. État des extincteurs.',
                'minutes' => 'Évacuation réalisée en 3 min 40 s. Les extincteurs du bâtiment B sont rechargés. Un second exercice est prévu en février.',
                'created_at' => $now,
            ],
        ]);

        DB::table('decision_rights')->insert([
            ['school_id' => $schoolId,
                'area' => 'finance', 'decision' => 'Approuver le budget annuel', 'deciding_role' => 'director', 'notes' => 'Après avis du conseil d’administration.', 'created_at' => $now],
            ['school_id' => $schoolId,
                'area' => 'finance', 'decision' => 'Engager une dépense hors budget', 'deciding_role' => 'director', 'notes' => 'Au-delà de 2 000 000 MGA, vote du conseil requis.', 'created_at' => $now],
            ['school_id' => $schoolId,
                'area' => 'academics', 'decision' => 'Valider les notes d’un trimestre', 'deciding_role' => 'academic_director', 'notes' => null, 'created_at' => $now],
            ['school_id' => $schoolId,
                'area' => 'staffing', 'decision' => 'Recruter un enseignant', 'deciding_role' => 'director', 'notes' => 'Sur proposition de la commission pédagogique.', 'created_at' => $now],
            ['school_id' => $schoolId,
                'area' => 'admissions', 'decision' => 'Admettre un élève hors secteur', 'deciding_role' => 'director', 'notes' => null, 'created_at' => $now],
            ['school_id' => $schoolId,
                'area' => 'safeguarding', 'decision' => 'Ouvrir une procédure disciplinaire', 'deciding_role' => 'director', 'notes' => 'Tuteurs informés sous 48 h.', 'created_at' => $now],
        ]);
    }
}
