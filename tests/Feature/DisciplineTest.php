<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\DisciplineCategory;
use App\Models\Level;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DisciplineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'discipline.view', 'discipline.manage', 'discipline.appeal', 'dashboard.view',
        ] as $permission) {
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

    private function student(string $number = 'STU-800'): Student
    {
        return Student::create([
            'student_number' => $number,
            'first_name' => 'Lova',
            'last_name' => 'Rakoto',
            'date_of_birth' => '2012-03-04',
        ]);
    }

    private function category(array $overrides = []): DisciplineCategory
    {
        return DisciplineCategory::create(array_merge([
            'name' => 'Perturbation du cours',
            'severity' => 2,
            'allowed_consequences' => null,
            'is_active' => true,
        ], $overrides));
    }

    private function incident(Student $student, DisciplineCategory $category, array $overrides = []): array
    {
        return array_merge([
            'student_id' => $student->id,
            'discipline_category_id' => $category->id,
            'occurred_at' => now()->subDays(2)->toDateTimeString(),
            'location' => 'Salle 12',
            'description' => 'Interruptions répétées pendant l’évaluation.',
        ], $overrides);
    }

    public function test_guests_cannot_read_the_register(): void
    {
        $this->getJson('/api/v1/discipline/incidents')->assertUnauthorized();
        $this->getJson('/api/v1/discipline/categories')->assertUnauthorized();
    }

    public function test_a_viewer_reads_but_cannot_write(): void
    {
        $student = $this->student();
        $category = $this->category();

        Sanctum::actingAs($this->userWith('discipline.view', 'discipline.manage'));
        $incident = $this->postJson('/api/v1/discipline/incidents', $this->incident($student, $category))
            ->assertCreated()
            ->assertJsonPath('status', 'open')
            ->json();

        Sanctum::actingAs($this->userWith('discipline.view'));

        $this->getJson('/api/v1/discipline/incidents')
            ->assertOk()
            ->assertJsonPath('data.0.id', $incident['id'])
            ->assertJsonPath('data.0.student_number', 'STU-800');

        $this->postJson('/api/v1/discipline/incidents', $this->incident($student, $category))->assertForbidden();
        $this->postJson('/api/v1/discipline/incidents/'.$incident['id'].'/actions', ['type' => 'conversation'])
            ->assertForbidden();
        $this->postJson('/api/v1/discipline/categories', ['name' => 'Autre', 'severity' => 1])->assertForbidden();
    }

    public function test_a_suspension_needs_the_notice_and_the_response(): void
    {
        $student = $this->student();
        $category = $this->category();

        Sanctum::actingAs($this->userWith('discipline.view', 'discipline.manage'));

        $incident = $this->postJson('/api/v1/discipline/incidents', $this->incident($student, $category))->json();

        // Both steps are named when they are missing.
        $this->postJson('/api/v1/discipline/incidents/'.$incident['id'].'/actions', [
            'type' => 'suspension',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addDays(2)->toDateString(),
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['notice_sent_at', 'response_at']);

        // A notice alone is not enough.
        $this->postJson('/api/v1/discipline/incidents/'.$incident['id'].'/actions', [
            'type' => 'suspension',
            'notice_sent_at' => now()->subDays(2)->toDateTimeString(),
        ])->assertStatus(422)->assertJsonValidationErrors('response_at');

        $this->postJson('/api/v1/discipline/incidents/'.$incident['id'].'/actions', [
            'type' => 'suspension',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addDays(2)->toDateString(),
            'notice_sent_at' => now()->subDays(3)->toDateTimeString(),
            'response_at' => now()->subDays(2)->toDateTimeString(),
        ])->assertCreated();

        $this->getJson('/api/v1/discipline/incidents/'.$incident['id'])
            ->assertOk()
            ->assertJsonPath('status', 'decided')
            ->assertJsonPath('actions.0.type', 'suspension');

        $this->assertDatabaseHas('discipline_actions', [
            'discipline_incident_id' => $incident['id'],
            'type' => 'suspension',
        ]);
    }

    public function test_an_expulsion_needs_a_second_approver(): void
    {
        $student = $this->student();
        $category = $this->category(['name' => 'Violence physique', 'severity' => 4]);
        $deciding = $this->userWith('discipline.view', 'discipline.manage');
        $other = $this->userWith('discipline.view');

        Sanctum::actingAs($deciding);
        $incident = $this->postJson('/api/v1/discipline/incidents', $this->incident($student, $category))->json();

        $dueProcess = [
            'type' => 'expulsion',
            'notice_sent_at' => now()->subDays(5)->toDateTimeString(),
            'response_at' => now()->subDays(4)->toDateTimeString(),
        ];

        $this->postJson('/api/v1/discipline/incidents/'.$incident['id'].'/actions', $dueProcess)
            ->assertStatus(422)
            ->assertJsonValidationErrors('second_approver_id');

        $this->postJson('/api/v1/discipline/incidents/'.$incident['id'].'/actions', [
            ...$dueProcess, 'second_approver_id' => $deciding->id,
        ])->assertStatus(422)->assertJsonValidationErrors('second_approver_id');

        $this->postJson('/api/v1/discipline/incidents/'.$incident['id'].'/actions', [
            ...$dueProcess, 'second_approver_id' => $other->id,
        ])->assertCreated()->assertJsonPath('second_approver_id', $other->id);
    }

    public function test_a_category_restricts_the_consequences_it_allows(): void
    {
        $student = $this->student();
        $category = $this->category(['name' => 'Retard répété', 'severity' => 1, 'allowed_consequences' => ['conversation']]);

        Sanctum::actingAs($this->userWith('discipline.view', 'discipline.manage'));
        $incident = $this->postJson('/api/v1/discipline/incidents', $this->incident($student, $category))->json();

        $this->postJson('/api/v1/discipline/incidents/'.$incident['id'].'/actions', ['type' => 'detention'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('type');

        $this->postJson('/api/v1/discipline/incidents/'.$incident['id'].'/actions', ['type' => 'conversation'])
            ->assertCreated();
    }

    public function test_an_appeal_records_its_grounds_and_closes_with_an_outcome(): void
    {
        $student = $this->student();
        $category = $this->category();

        Sanctum::actingAs($this->userWith('discipline.view', 'discipline.manage'));
        $incident = $this->postJson('/api/v1/discipline/incidents', $this->incident($student, $category))->json();
        $action = $this->postJson('/api/v1/discipline/incidents/'.$incident['id'].'/actions', [
            'type' => 'detention',
            'starts_on' => today()->toDateString(),
        ])->json();

        // Lodging an appeal is its own permission.
        Sanctum::actingAs($this->userWith('discipline.view'));
        $this->postJson('/api/v1/discipline/actions/'.$action['id'].'/appeals', ['grounds' => 'Contestation.'])
            ->assertForbidden();

        Sanctum::actingAs($this->userWith('discipline.view', 'discipline.appeal'));

        $this->postJson('/api/v1/discipline/actions/'.$action['id'].'/appeals', ['grounds' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors('grounds');

        $appeal = $this->postJson('/api/v1/discipline/actions/'.$action['id'].'/appeals', [
            'grounds' => 'Le tuteur conteste la sanction.',
            'lodged_at' => today()->toDateString(),
        ])->assertCreated()->assertJsonPath('open', true)->json();

        $this->getJson('/api/v1/discipline/incidents/'.$incident['id'])->assertJsonPath('status', 'appealed');

        // An appeal cannot be closed without an outcome.
        $this->postJson('/api/v1/discipline/appeals/'.$appeal['id'].'/close', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('outcome');

        $this->postJson('/api/v1/discipline/appeals/'.$appeal['id'].'/close', [
            'outcome' => 'Sanction ramenée à une heure de retenue.',
        ])->assertOk()->assertJsonPath('open', false);

        $this->assertDatabaseHas('discipline_appeals', [
            'id' => $appeal['id'],
            'outcome' => 'Sanction ramenée à une heure de retenue.',
        ]);
        $this->getJson('/api/v1/discipline/incidents/'.$incident['id'])
            ->assertJsonPath('status', 'closed')
            ->assertJsonPath('actions.0.appeals.0.outcome', 'Sanction ramenée à une heure de retenue.');
    }

    public function test_the_register_exports_as_csv(): void
    {
        $student = $this->student('STU-855');
        $category = $this->category();

        Sanctum::actingAs($this->userWith('discipline.view', 'discipline.manage'));
        $this->postJson('/api/v1/discipline/incidents', $this->incident($student, $category))->assertCreated();

        $response = $this->get('/api/v1/discipline/export')->assertOk();

        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $body = $response->streamedContent();

        $this->assertStringContainsString('STU-855', $body);
        $this->assertStringContainsString('Perturbation du cours', $body);
    }

    public function test_unexcused_absence_over_ten_percent_suggests_a_case(): void
    {
        $term = $this->term();
        $classroom = $this->classroom();

        $watched = $this->student('STU-860');
        $clean = $this->student('STU-861');

        Sanctum::actingAs($this->userWith('discipline.view'));

        // Ten calls each: one student misses one (10 %), the other is always there.
        for ($day = 1; $day <= 10; $day++) {
            $session = AttendanceSession::create([
                'class_id' => $classroom->id,
                'term_id' => $term->id,
                'session_date' => today()->subDays($day)->toDateString(),
                'taken_by' => User::firstOrFail()->id,
            ]);

            AttendanceRecord::create([
                'session_id' => $session->id,
                'student_id' => $watched->id,
                'status' => $day === 1 ? 'absent' : 'present',
                'marked_by' => User::firstOrFail()->id,
            ]);
            AttendanceRecord::create([
                'session_id' => $session->id,
                'student_id' => $clean->id,
                'status' => 'present',
                'marked_by' => User::firstOrFail()->id,
            ]);
        }

        $watchlist = $this->getJson('/api/v1/discipline/watchlist?term_id='.$term->id)->assertOk()->json();

        $this->assertSame(1, $watchlist['count']);
        $this->assertSame('STU-860', $watchlist['items'][0]['student_number']);
        $this->assertEquals(10, $watchlist['items'][0]['rate']);
        $this->assertSame(0, $watchlist['items'][0]['open_cases']);
    }

    public function test_the_stats_count_by_category_and_class(): void
    {
        $term = $this->term();
        $classroom = $this->classroom();
        $student = $this->student();
        $category = $this->category();

        $student->enrollments()->create([
            'academic_year_id' => $classroom->academic_year_id,
            'class_id' => $classroom->id,
            'start_date' => today()->subMonths(2)->toDateString(),
            'status' => 'active',
        ]);

        Sanctum::actingAs($this->userWith('discipline.view', 'discipline.manage'));

        $this->postJson('/api/v1/discipline/incidents', $this->incident($student, $category, ['term_id' => $term->id]))->assertCreated();
        $this->postJson('/api/v1/discipline/incidents', $this->incident($student, $category, ['term_id' => $term->id]))->assertCreated();

        $stats = $this->getJson('/api/v1/discipline/stats?term_id='.$term->id)->assertOk()->json();

        $this->assertSame(2, $stats['total']);
        $this->assertSame('Perturbation du cours', $stats['by_category'][0]['name']);
        $this->assertSame(2, $stats['by_category'][0]['total']);
        $this->assertSame($classroom->name, $stats['by_class'][0]['name']);
        $this->assertSame(2, $stats['by_class'][0]['total']);
    }

    public function test_the_dashboard_shows_discipline_counts_only_with_the_permission(): void
    {
        Sanctum::actingAs($this->userWith('discipline.view', 'discipline.manage'));
        $this->postJson('/api/v1/discipline/incidents', $this->incident($this->student(), $this->category()))->assertCreated();

        Sanctum::actingAs($this->userWith('dashboard.view', 'discipline.view'));
        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('discipline.open_incidents', 1);

        Sanctum::actingAs($this->userWith('dashboard.view'));
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('discipline', null);
    }

    private function term(): Term
    {
        $year = AcademicYear::create([
            'name' => '2026-2027',
            'start_date' => today()->subMonths(3)->toDateString(),
            'end_date' => today()->addMonths(6)->toDateString(),
            'status' => 'active',
            'is_current' => true,
        ]);

        return Term::create([
            'academic_year_id' => $year->id,
            'name' => 'Trimestre 1',
            'sequence' => 1,
            'start_date' => today()->subMonths(2)->toDateString(),
            'end_date' => today()->addMonths(1)->toDateString(),
            'data_entry_open' => true,
            'weight' => 1,
        ]);
    }

    private function classroom(): Classroom
    {
        $year = AcademicYear::query()->firstOrFail();

        $level = Level::create(['code' => 'TLE-A', 'name' => 'Terminale A', 'cycle' => 'secondary', 'sort_order' => 1]);

        return Classroom::create([
            'academic_year_id' => $year->id,
            'level_id' => $level->id,
            'name' => 'A',
            'capacity' => 40,
        ]);
    }
}
