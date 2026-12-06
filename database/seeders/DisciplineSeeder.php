<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\GuardsDemoData;
use App\Models\DisciplineAction;
use App\Models\DisciplineCategory;
use App\Models\DisciplineIncident;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Seeder;

class DisciplineSeeder extends Seeder
{
    use GuardsDemoData;

    public function run(): void
    {
        $this->guardDemoData();

        if (DisciplineCategory::query()->exists()) {
            return;
        }

        $categories = [
            ['name' => 'Retard répété', 'severity' => 1, 'description' => 'Arrivées tardives sans motif.', 'allowed_consequences' => ['conversation', 'parent_contact', 'detention']],
            ['name' => 'Perturbation du cours', 'severity' => 2, 'description' => 'Bruit, interruptions, refus de travailler.', 'allowed_consequences' => ['conversation', 'parent_contact', 'detention', 'restorative']],
            ['name' => 'Absence non justifiée', 'severity' => 2, 'description' => 'Absences répétées sans justification.', 'allowed_consequences' => ['parent_contact', 'detention', 'restorative', 'suspension']],
            ['name' => 'Insolence envers un adulte', 'severity' => 3, 'description' => 'Propos irrespectueux envers un membre du personnel.', 'allowed_consequences' => ['parent_contact', 'detention', 'restorative', 'suspension']],
            ['name' => 'Violence physique', 'severity' => 4, 'description' => 'Coups, bagarres, intimidation.', 'allowed_consequences' => ['restorative', 'suspension', 'expulsion']],
        ];

        foreach ($categories as $category) {
            DisciplineCategory::create($category + ['is_active' => true]);
        }

        $students = Student::query()->orderBy('id')->limit(5)->get();
        if ($students->count() < 3) {
            return;
        }

        $byName = DisciplineCategory::query()->get()->keyBy('name');
        $termId = Term::query()->where('data_entry_open', true)->value('id');
        $dean = User::query()->orderBy('id')->first();
        $second = User::query()->orderByDesc('id')->first();

        $late = DisciplineIncident::create([
            'student_id' => $students[0]->id,
            'discipline_category_id' => $byName['Retard répété']->id,
            'occurred_at' => now()->subDays(12)->setTime(8, 20),
            'location' => 'Portail principal',
            'description' => 'Troisième arrivée après 8 h 10 cette semaine.',
            'status' => 'decided',
            'term_id' => $termId,
            'created_by' => $dean?->id,
        ]);
        $late->actions()->create([
            'type' => 'parent_contact',
            'starts_on' => today()->subDays(10)->toDateString(),
            'decided_by' => $dean?->id,
            'decided_at' => now()->subDays(10),
            'note' => 'Appel au tuteur, horaires rappelés.',
            'created_by' => $dean?->id,
        ]);

        $absence = DisciplineIncident::create([
            'student_id' => $students[1]->id,
            'discipline_category_id' => $byName['Absence non justifiée']->id,
            'occurred_at' => now()->subDays(8)->setTime(9, 0),
            'location' => 'Vie scolaire',
            'description' => 'Cinq demi-journées non justifiées sur le mois.',
            'status' => 'appealed',
            'term_id' => $termId,
            'created_by' => $dean?->id,
        ]);
        $suspension = $absence->actions()->create([
            'type' => 'suspension',
            'starts_on' => today()->subDays(4)->toDateString(),
            'ends_on' => today()->addDays(2)->toDateString(),
            'notice_sent_at' => now()->subDays(6),
            'response_at' => now()->subDays(5),
            'decided_by' => $dean?->id,
            'decided_at' => now()->subDays(4),
            'note' => 'Deux jours de suspension, retour accompagné du tuteur.',
            'created_by' => $dean?->id,
        ]);
        $suspension->appeals()->create([
            'lodged_at' => today()->subDays(3)->toDateString(),
            'grounds' => 'Le tuteur conteste la durée et demande un entretien.',
        ]);

        $violence = DisciplineIncident::create([
            'student_id' => $students[2]->id,
            'discipline_category_id' => $byName['Violence physique']->id,
            'occurred_at' => now()->subDays(2)->setTime(10, 45),
            'location' => 'Cour de récréation',
            'description' => 'Altercation avec un camarade, deux témoins.',
            'witnesses' => 'Deux élèves de la même classe.',
            'status' => 'under_review',
            'term_id' => $termId,
            'created_by' => $dean?->id,
        ]);
        $violence->actions()->create([
            'type' => 'restorative',
            'starts_on' => today()->addDay()->toDateString(),
            'decided_by' => $second?->id,
            'decided_at' => now(),
            'note' => 'Médiation avec les deux élèves et le conseiller.',
            'second_approver_id' => $second?->id,
            'created_by' => $dean?->id,
        ]);

        DisciplineIncident::create([
            'student_id' => $students[0]->id,
            'discipline_category_id' => $byName['Perturbation du cours']->id,
            'occurred_at' => now()->subDays(1)->setTime(14, 10),
            'location' => 'Salle 12',
            'description' => 'Interruptions répétées pendant l’évaluation.',
            'status' => 'open',
            'term_id' => $termId,
            'created_by' => $dean?->id,
        ]);
    }
}
