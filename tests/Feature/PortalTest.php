<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Complaint;
use App\Models\ConferenceSlot;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Level;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year;

    private Classroom $classroom;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['portal.view', 'conferences.manage', 'complaints.manage'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->year = AcademicYear::create([
            'name' => '2026-2027',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonths(10)->toDateString(),
            'status' => 'active',
            'is_current' => true,
        ]);
        $level = Level::create(['code' => '6E', 'name' => 'Sixième', 'cycle' => 'secondary', 'sort_order' => 1]);
        $this->classroom = Classroom::create([
            'academic_year_id' => $this->year->id,
            'level_id' => $level->id,
            'name' => 'A',
            'capacity' => 40,
        ]);
    }

    private function family(string $number, array $flags = []): array
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->givePermissionTo('portal.view');

        $guardian = Guardian::create([
            'user_id' => $user->id,
            'first_name' => 'Parent',
            'last_name' => $number,
            'phone' => '03400000'.substr($number, -2),
            'email' => strtolower($number).'@example.mg',
        ]);

        $student = Student::create([
            'first_name' => 'Élève',
            'last_name' => $number,
            'student_number' => $number,
            'date_of_birth' => '2012-01-01',
            'status' => 'enrolled',
        ]);

        Enrollment::create([
            'student_id' => $student->id,
            'class_id' => $this->classroom->id,
            'academic_year_id' => $this->year->id,
            'start_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        StudentGuardian::create([
            'student_id' => $student->id,
            'guardian_id' => $guardian->id,
            'relationship' => 'parent',
            'is_primary_contact' => true,
            'can_view_academic' => $flags['academic'] ?? true,
            'can_view_finance' => $flags['finance'] ?? false,
            'verified_at' => ($flags['verified'] ?? true) ? now() : null,
            'revoked_at' => ($flags['revoked'] ?? false) ? now() : null,
        ]);

        return [$user, $guardian, $student];
    }

    private function term(): Term
    {
        return Term::create([
            'academic_year_id' => $this->year->id,
            'name' => 'Trimestre 1',
            'sequence' => 1,
            'start_date' => now()->subMonths(2)->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'data_entry_open' => true,
            'weight' => 1,
        ]);
    }

    public function test_guests_cannot_reach_the_portal(): void
    {
        $this->getJson('/api/v1/portal/children')->assertUnauthorized();
    }

    public function test_a_guardian_sees_only_verified_linked_children(): void
    {
        [$user, , $student] = $this->family('ST-1');
        $this->family('ST-2', ['verified' => false]);
        $this->family('ST-3', ['revoked' => true]);

        Sanctum::actingAs($user);

        $children = $this->getJson('/api/v1/portal/children')->assertOk()->json();

        $this->assertCount(1, $children);
        $this->assertSame($student->id, $children[0]['id']);
    }

    public function test_finance_is_refused_when_the_link_flag_is_false(): void
    {
        [$user, , $student] = $this->family('ST-4', ['finance' => false]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/portal/children/'.$student->id.'/invoices')->assertForbidden();
        $this->getJson('/api/v1/portal/children/'.$student->id.'/receipts')->assertForbidden();
        $this->getJson('/api/v1/portal/children/'.$student->id.'/attendance')->assertOk();
    }

    public function test_finance_is_visible_when_the_link_flag_is_true(): void
    {
        [$user, , $student] = $this->family('ST-5', ['finance' => true]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/portal/children/'.$student->id.'/invoices')
            ->assertOk()
            ->assertJsonPath('summary.outstanding', 0);
    }

    public function test_an_unlinked_student_cannot_be_read_by_id(): void
    {
        [$user] = $this->family('ST-6');
        [, , $stranger] = $this->family('ST-7', ['verified' => false]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/portal/children/'.$stranger->id.'/grades')->assertForbidden();
    }

    public function test_only_published_report_cards_reach_families(): void
    {
        [$user, , $student] = $this->family('ST-8');
        $term = $this->term();

        ReportCard::create([
            'student_id' => $student->id,
            'class_id' => $this->classroom->id,
            'academic_year_id' => $this->year->id,
            'term_id' => $term->id,
            'version' => 1,
            'status' => 'draft',
            'generated_at' => now(),
            'created_at' => now(),
        ]);
        ReportCard::create([
            'student_id' => $student->id,
            'class_id' => $this->classroom->id,
            'academic_year_id' => $this->year->id,
            'term_id' => $term->id,
            'version' => 2,
            'status' => 'published',
            'generated_at' => now(),
            'published_at' => now(),
            'created_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $cards = $this->getJson('/api/v1/portal/children/'.$student->id.'/report-cards')->assertOk()->json();

        $this->assertCount(1, $cards);
        $this->assertSame(2, $cards[0]['version']);
    }

    public function test_a_slot_cannot_be_booked_past_its_capacity(): void
    {
        [$firstUser, , $firstStudent] = $this->family('ST-9');
        [$secondUser, , $secondStudent] = $this->family('ST-10');

        $slot = ConferenceSlot::create([
            'staff_id' => \App\Models\Staff::create([
                'employee_number' => 'EMP-PORTAL-1',
                'first_name' => 'Prof',
                'last_name' => 'Test',
                'position' => 'Enseignant',
                'employment_status' => 'active',
                'hire_date' => now()->subYear()->toDateString(),
            ])->id,
            'conference_date' => now()->addDays(3)->toDateString(),
            'start_time' => '14:00',
            'duration_minutes' => 15,
            'capacity' => 1,
            'is_active' => true,
        ]);

        Sanctum::actingAs($firstUser);
        $this->postJson('/api/v1/portal/conferences/'.$slot->id.'/book', ['student_id' => $firstStudent->id])
            ->assertCreated();

        Sanctum::actingAs($secondUser);
        $this->postJson('/api/v1/portal/conferences/'.$slot->id.'/book', ['student_id' => $secondStudent->id])
            ->assertStatus(422);

        $this->assertDatabaseCount('conference_bookings', 1);
    }

    public function test_a_complaint_past_its_deadline_is_flagged(): void
    {
        [$user, $guardian, $student] = $this->family('ST-11');

        Complaint::create([
            'submitted_by_guardian' => $guardian->id,
            'student_id' => $student->id,
            'category' => 'fees',
            'description' => 'Double facturation.',
            'status' => 'submitted',
            'response_due_at' => now()->subDays(2),
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/portal/complaints')
            ->assertOk()
            ->assertJsonPath('0.overdue', true)
            ->assertJsonPath('0.days_overdue', 2);
    }

    public function test_filing_a_complaint_sets_its_response_deadline(): void
    {
        [$user, , $student] = $this->family('ST-12');

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/portal/complaints', [
            'student_id' => $student->id,
            'category' => 'academic',
            'description' => 'La note de mathématiques est erronée.',
        ])->assertCreated()->assertJsonPath('status', 'submitted');

        $this->assertNotNull(Complaint::query()->firstOrFail()->response_due_at);
    }
}
