<?php

namespace Database\Seeders;

use App\Models\EquityFlag;
use App\Models\Student;
use App\Models\User;
use App\Services\EquityReportService;
use Illuminate\Database\Seeder;

class EquitySeeder extends Seeder
{
    public function run(): void
    {
        if (EquityFlag::query()->exists()) {
            return;
        }

        $actor = User::query()->orderBy('id')->first();
        $students = Student::query()->where('status', 'enrolled')->orderBy('id')->limit(6)->get(['id']);

        if (! $actor || $students->count() < 2) {
            return;
        }

        $equity = app(EquityReportService::class);
        $types = array_keys(EquityFlag::TYPES);

        foreach ($students as $index => $student) {
            $equity->recordFlag([
                'student_id' => $student->id,
                'type' => $types[$index % count($types)],
                'note' => 'Marqueur de démonstration saisi par le jeu de données.',
                'confidential' => true,
            ], $actor);
        }
    }
}
