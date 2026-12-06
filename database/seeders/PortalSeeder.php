<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\GuardsDemoData;
use App\Models\Complaint;
use App\Models\ConferenceSlot;
use App\Models\Guardian;
use App\Models\Staff;
use App\Models\Term;
use App\Services\PortalService;
use Illuminate\Database\Seeder;

class PortalSeeder extends Seeder
{
    use GuardsDemoData;

    public function run(): void
    {
        $this->guardDemoData();

        $staff = Staff::query()->orderBy('id')->limit(2)->get();
        $term = Term::query()->orderBy('id')->first();

        if ($staff->isEmpty() || ConferenceSlot::query()->exists()) {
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

        if (Complaint::query()->exists()) {
            return;
        }

        // The complaint must come from a real guardian login with a verified link,
        // otherwise the service refuses it as a non-guardian account.
        $guardian = Guardian::query()
            ->whereNotNull('user_id')
            ->whereHas('students', fn ($query) => $query->whereNotNull('student_guardians.verified_at')
                ->whereNull('student_guardians.revoked_at'))
            ->orderBy('id')
            ->first();

        if (! $guardian || ! $guardian->user) {
            return;
        }

        $student = $guardian->students()
            ->wherePivotNotNull('verified_at')
            ->wherePivotNull('revoked_at')
            ->orderBy('students.id')
            ->first();

        if (! $student) {
            return;
        }

        app(PortalService::class)->fileComplaint($guardian->user, [
            'student_id' => $student->id,
            'category' => 'fees',
            'description' => 'La facture du trimestre affiche deux fois les frais de transport.',
        ]);
    }
}
