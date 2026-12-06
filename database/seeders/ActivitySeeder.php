<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\GuardsDemoData;
use App\Models\Activity;
use App\Models\ActivityConsent;
use App\Models\ActivityEvent;
use App\Models\ActivityMember;
use App\Models\Document;
use App\Models\Guardian;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\ActivityService;
use Illuminate\Database\Seeder;

class ActivitySeeder extends Seeder
{
    use GuardsDemoData;

    public function run(): void
    {
        $this->guardDemoData();

        if (Activity::query()->exists()) {
            return;
        }

        $actor = User::query()->orderBy('id')->first();
        if (! $actor) {
            return;
        }

        $term = Term::query()->orderBy('id')->first();
        $students = Student::query()->orderBy('id')->limit(6)->get();
        $guardians = Guardian::query()->orderBy('id')->limit(3)->get();
        $staff = Staff::query()->orderBy('id')->limit(3)->get();
        $service = app(ActivityService::class);

        $club = $service->storeActivity([
            'type' => 'club',
            'title' => 'Club de robotique',
            'term_id' => $term?->id,
            'advisor_staff_id' => $staff->first()?->id,
            'capacity' => 15,
            'fee_amount' => 50000,
            'description' => 'Construction et programmation de robots pour le concours inter-écoles.',
        ], $actor);

        $sport = $service->storeActivity([
            'type' => 'sport',
            'title' => 'Équipe de football',
            'term_id' => $term?->id,
            'advisor_staff_id' => $staff->get(1)?->id,
            'capacity' => 22,
            'fee_amount' => 30000,
            'description' => 'Entraînement deux fois par semaine, matchs le samedi.',
        ], $actor);

        foreach ($students->take(4) as $i => $student) {
            try {
                $service->addMember($club, [
                    'student_id' => $student->id,
                    'role' => $i === 0 ? 'captain' : 'member',
                    'joined_on' => now()->subDays(20)->toDateString(),
                ], $actor);
            } catch (\Throwable $e) {
                // ineligible: still record? service throws; skip
            }
        }
        foreach ($students->slice(2, 4) as $student) {
            try {
                $service->addMember($sport, [
                    'student_id' => $student->id,
                    'role' => 'member',
                    'joined_on' => now()->subDays(15)->toDateString(),
                ], $actor);
            } catch (\Throwable $e) {
            }
        }

        $trip = $service->storeActivity([
            'type' => 'trip',
            'title' => 'Sortie pédagogique au musée',
            'term_id' => $term?->id,
            'advisor_staff_id' => $staff->first()?->id,
            'capacity' => 30,
            'fee_amount' => 20000,
            'description' => 'Visite guidée du musée national.',
        ], $actor);

        $members = $students->take(3);
        foreach ($members as $student) {
            try {
                $service->addMember($trip, [
                    'student_id' => $student->id,
                    'role' => 'member',
                    'joined_on' => now()->subDays(10)->toDateString(),
                ], $actor);
            } catch (\Throwable $e) {
            }
        }

        $event = $service->storeEvent([
            'activity_id' => $trip->id,
            'title' => 'Sortie au musée national',
            'starts_at' => now()->addDays(14)->toDateTimeString(),
            'ends_at' => now()->addDays(14)->addHours(6)->toDateTimeString(),
            'location' => 'Musée national',
            'transport_mode' => 'bus',
            'consents_required' => true,
            'notes' => 'Prévoir casquette et eau.',
        ], $actor);

        // risk assessment document
        $doc = Document::query()->orderBy('id')->first();
        if ($doc) {
            $service->updateEvent($event, ['risk_assessment_document_id' => $doc->id], $actor);
        }

        // consents for first two students
        foreach ($members->take(2) as $i => $student) {
            $guardian = $guardians->get($i % max(1, $guardians->count()));
            if (! $guardian) {
                continue;
            }
            $service->recordConsent($event, [
                'student_id' => $student->id,
                'guardian_id' => $guardian->id,
                'signed_at' => now()->subDays(3)->toDateTimeString(),
                'medical_snapshot' => 'Aucune allergie connue.',
            ], $actor);
        }
    }
}