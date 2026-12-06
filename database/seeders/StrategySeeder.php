<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\GuardsDemoData;
use App\Models\Staff;
use App\Models\StrategicPlan;
use App\Models\Term;
use App\Models\User;
use App\Services\ImprovementPlanService;
use Illuminate\Database\Seeder;

class StrategySeeder extends Seeder
{
    use GuardsDemoData;

    public function run(): void
    {
        $this->guardDemoData();

        if (StrategicPlan::query()->exists()) {
            return;
        }

        $actor = User::query()->orderBy('id')->first();

        if (! $actor) {
            return;
        }

        $strategy = app(ImprovementPlanService::class);
        $values = collect($strategy->metrics())->keyBy('key');
        $term = Term::query()->where('data_entry_open', true)->orderBy('start_date')->first();
        $owner = Staff::query()->where('staff_type', 'administrative')->orderBy('id')->value('id');
        $period = $term ? $term->start_date->format('Y').'-T'.$term->sequence : $strategy->currentPeriod();

        $plan = $strategy->createPlan([
            'name' => 'Plan stratégique 2026-2029',
            'period_start' => '2026-09-01',
            'period_end' => '2029-06-30',
            'mission' => 'Former des élèves autonomes, bilingues et responsables, capables de réussir dans l’enseignement supérieur.',
            'vision' => 'Être l’établissement de référence de la région pour la qualité de ses résultats et son accompagnement des familles.',
            'values' => ['Exigence', 'Bienveillance', 'Intégrité', 'Ouverture'],
        ], $actor);

        $goals = [
            ['title' => 'Porte le taux de présence à 95 %', 'metric' => 'attendance_rate', 'target' => 95],
            ['title' => 'Atteindre 80 % de réussite aux compositions', 'metric' => 'pass_rate', 'target' => 80],
            ['title' => 'Réduire les incidents disciplinaires à 15 pour 100 élèves', 'metric' => 'discipline_rate', 'target' => 15],
        ];

        foreach ($goals as $definition) {
            $baseline = $values[$definition['metric']]['value'] ?? null;

            $goal = $strategy->addGoal($plan, $definition + [
                'baseline' => $baseline,
                'owner_staff_id' => $owner,
                'due_on' => '2029-06-30',
            ], $actor);

            if ($baseline !== null) {
                // A plan with one quarter already measured: the screen has a trend.
                $strategy->recordProgress($goal, [
                    'period' => $period,
                    'term_id' => $term?->id,
                    'value' => $definition['metric'] === 'discipline_rate'
                        ? round(max(0, $baseline - 2), 1)
                        : round(min(100, $baseline + 2), 1),
                    'note' => 'Relevé de fin de trimestre.',
                ], $actor);
            }
        }

        $strategy->approve($plan, ['approved_on' => '2026-10-01'], $actor);
    }
}
