<?php

namespace Database\Seeders;

use App\Models\EquityFlag;
use App\Models\Student;
use App\Models\User;
use App\Services\EquityReportService;
use Database\Seeders\Concerns\GuardsDemoData;
use Illuminate\Database\Seeder;

class EquitySeeder extends Seeder
{
    use GuardsDemoData;

    /**
     * Marker sizes deliberately straddle the suppression threshold: one group of
     * six reads normally, three smaller groups are hidden. That is the story the
     * equity screen tells, so the demo should show both halves of it.
     */
    public function run(): void
    {
        $this->guardDemoData();

        if (EquityFlag::query()->exists()) {
            return;
        }

        $actor = User::query()->orderBy('id')->first();
        $students = Student::query()->where('status', 'enrolled')->orderBy('id')->limit(18)->get(['id']);

        if (! $actor || $students->count() < 4) {
            return;
        }

        $notes = [
            'support_needs' => 'Plan de soutien en mathématiques, tiers-temps aux évaluations.',
            'disability' => 'Aménagement d’accès et adaptation des supports écrits.',
            'language' => 'Français langue seconde, lexique bilingue autorisé.',
            'financial_hardship' => 'Dossier social en cours, échéancier adapté avec la comptabilité.',
        ];

        $plan = array_merge(
            array_fill(0, 6, 'support_needs'),
            array_fill(0, 3, 'disability'),
            array_fill(0, 4, 'language'),
            array_fill(0, 5, 'financial_hardship'),
        );

        $equity = app(EquityReportService::class);

        foreach ($students as $index => $student) {
            $type = $plan[$index] ?? null;

            if ($type === null) {
                continue;
            }

            $equity->recordFlag([
                'student_id' => $student->id,
                'type' => $type,
                'note' => $notes[$type],
                'confidential' => true,
            ], $actor);
        }
    }
}
