<?php

namespace Database\Seeders;

use App\Models\ConferenceSlot;
use App\Models\Guardian;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\PortalService;
use Illuminate\Database\Seeder;

class PortalSeeder extends Seeder
{
    public function run(): void
    {
        $staff = Staff::query()->orderBy('id')->limit(2)->get();
        $term = Term::query()->orderBy('id')->first();
        $actor = User::query()->orderBy('id')->first();

        if ($staff->isEmpty() || ! $actor || ConferenceSlot::query()->exists()) {
            return;
        }

        foreach ($staff as $index => $member) {
            ConferenceSlot::create([
                'staff_id' => $member->id,
                'term_id' => $term?->id,
                'conference_date' => now()->addDays(7 + $index)->toDateString(),
                'start_time' => $index === 0 ? '14:00' : '15:00',
                'duration_minutes' => 15,
                'capacity' => 4,
                'location' => 'Salle des professeurs',
                'is_active' => true,
            ]);
        }

        $guardian = Guardian::query()->orderBy('id')->first();
        $student = Student::query()->orderBy('id')->first();

        if (! $guardian || ! $student) {
            return;
        }

        app(PortalService::class)->fileComplaint($guardian->user ?? $actor, [
            'student_id' => $student->id,
            'category' => 'fees',
            'description' => 'La facture du trimestre affiche deux fois les frais de transport.',
        ]);
    }
}
