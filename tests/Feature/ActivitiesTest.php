<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\ActivityEvent;
use App\Models\ActivityMember;
use App\Models\Document;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ActivitiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['activities.view', 'activities.manage', 'students.view', 'dashboard.view'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create(['status' => 'active']);

        foreach ($permissions as $permission) {
            $user->givePermissionTo($permission);
        }

        return $user;
    }

    public function test_guests_cannot_read_activities(): void
    {
        $this->getJson('/api/v1/activities')->assertUnauthorized();
    }

    public function test_a_viewer_reads_but_cannot_manage(): void
    {
        Sanctum::actingAs($this->userWith('activities.view'));

        $this->getJson('/api/v1/activities')->assertOk();

        $this->postJson('/api/v1/activities', [
            'type' => 'club',
            'title' => 'Club test',
        ])->assertForbidden();
    }

    public function test_an_ineligible_student_is_blocked_from_joining(): void
    {
        Sanctum::actingAs($this->userWith('activities.view', 'activities.manage'));

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $term = Term::create(['name' => 'T1', 'academic_year_id' => $year->id, 'sequence' => 1, 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(3)->toDateString()]);
        $activity = Activity::create(['type' => 'club', 'title' => 'Club test', 'term_id' => $term->id, 'is_active' => true]);

        $student = Student::create(['first_name' => 'Jean', 'last_name' => 'Test', 'student_number' => 'ST-1', 'date_of_birth' => '2010-01-01', 'status' => 'enrolled']);

                $this->postJson('/api/v1/activities/'.$activity->id.'/members', [
            'student_id' => $student->id,
        ])->assertStatus(422);

        $this->assertDatabaseMissing('activity_members', ['activity_id' => $activity->id, 'student_id' => $student->id]);
    }

    public function test_a_trip_cannot_move_to_ready_without_risk_assessment_and_consents(): void
    {
        Sanctum::actingAs($this->userWith('activities.view', 'activities.manage'));

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $term = Term::create(['name' => 'T1', 'academic_year_id' => $year->id, 'sequence' => 1, 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(3)->toDateString()]);
        $activity = Activity::create(['type' => 'trip', 'title' => 'Sortie test', 'term_id' => $term->id, 'is_active' => true]);

        $student = Student::create(['first_name' => 'Marie', 'last_name' => 'Test', 'student_number' => 'ST-2', 'date_of_birth' => '2010-01-01', 'status' => 'enrolled']);
        ActivityMember::create([
            'activity_id' => $activity->id,
            'student_id' => $student->id,
            'role' => 'member',
            'joined_on' => now()->toDateString(),
            'eligibility_ok' => true,
        ]);

        $event = ActivityEvent::create([
            'activity_id' => $activity->id,
            'starts_at' => now()->addDays(5),
            'status' => 'planned',
            'consents_required' => true,
        ]);

        // No risk assessment, no consent -> cannot be ready.
        $this->putJson('/api/v1/activities/events/'.$event->id, ['status' => 'ready'])
            ->assertStatus(422);

        // Add risk assessment but still no consent.
        $doc = Document::create(['owner_type' => 'activity', 'owner_id' => $activity->id, 'category' => 'risk_assessment', 'title' => 'risk.pdf', 'storage_path' => 'docs/risk.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 100]);
        $this->putJson('/api/v1/activities/events/'.$event->id, ['risk_assessment_document_id' => $doc->id])
            ->assertOk();
        $this->putJson('/api/v1/activities/events/'.$event->id, ['status' => 'ready'])
            ->assertStatus(422);

        // Record consent for the attending student.
        $guardian = Guardian::create(['first_name' => 'Parent', 'last_name' => 'Test', 'phone' => '0340000000']);
        $this->postJson('/api/v1/activities/events/'.$event->id.'/consents', [
            'student_id' => $student->id,
            'guardian_id' => $guardian->id,
        ])->assertCreated();

        // Now ready succeeds.
        $this->putJson('/api/v1/activities/events/'.$event->id, ['status' => 'ready'])
            ->assertOk()
            ->assertJsonPath('status', 'ready');
    }

    public function test_student_activities_endpoint_returns_memberships(): void
    {
        Sanctum::actingAs($this->userWith('activities.view', 'activities.manage'));

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $term = Term::create(['name' => 'T1', 'academic_year_id' => $year->id, 'sequence' => 1, 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(3)->toDateString()]);
        $activity = Activity::create(['type' => 'club', 'title' => 'Club test', 'term_id' => $term->id, 'is_active' => true]);
        $student = Student::create(['first_name' => 'Jean', 'last_name' => 'Test', 'student_number' => 'ST-3', 'date_of_birth' => '2010-01-01', 'status' => 'enrolled']);
        ActivityMember::create([
            'activity_id' => $activity->id,
            'student_id' => $student->id,
            'role' => 'member',
            'joined_on' => now()->toDateString(),
            'eligibility_ok' => true,
        ]);

        $this->getJson('/api/v1/students/'.$student->id.'/activities')
            ->assertOk()
            ->assertJsonFragment(['activity' => 'Club test']);
    }
}
