<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Level;
use App\Models\StrategicPlan;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class StrategyTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year;

    private Classroom $classroom;

    private Term $term;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['strategy.view', 'strategy.manage'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->year = AcademicYear::create([
            'name' => '2026-2027',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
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
        $this->term = Term::create([
            'academic_year_id' => $this->year->id,
            'name' => 'Trimestre 1',
            'sequence' => 1,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'data_entry_open' => true,
            'weight' => 1,
        ]);
    }

    private function manager(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->givePermissionTo(['strategy.view', 'strategy.manage']);

        return $user;
    }

    public function test_guests_cannot_reach_the_strategy_screen(): void
    {
        $this->getJson('/api/v1/strategy/plans')->assertUnauthorized();
    }

    public function test_a_plan_cannot_be_approved_without_a_measurable_goal(): void
    {
        Sanctum::actingAs($this->manager());

        $plan = $this->postJson('/api/v1/strategy/plans', [
            'name' => 'Plan 2026-2029',
            'period_start' => '2026-09-01',
            'period_end' => '2029-06-30',
        ])->assertCreated()->json();

        $this->postJson('/api/v1/strategy/plans/'.$plan['id'].'/approve')
            ->assertStatus(422)
            ->assertJsonValidationErrors('goals');
    }

    public function test_an_approved_plan_can_only_change_through_a_new_version(): void
    {
        Sanctum::actingAs($this->manager());

        $plan = $this->postJson('/api/v1/strategy/plans', [
            'name' => 'Plan 2026-2029',
            'period_start' => '2026-09-01',
            'period_end' => '2029-06-30',
            'values' => ['Exigence', 'Intégrité'],
        ])->assertCreated()->json();

        $this->postJson('/api/v1/strategy/plans/'.$plan['id'].'/goals', [
            'title' => 'Porte le taux de présence à 95 %',
            'metric' => 'attendance_rate',
            'baseline' => 88,
            'target' => 95,
        ])->assertCreated()->assertJsonPath('direction', 'up');

        $this->postJson('/api/v1/strategy/plans/'.$plan['id'].'/approve')
            ->assertOk()
            ->assertJsonPath('status', 'approved')
            ->assertJsonPath('editable', false);

        $this->putJson('/api/v1/strategy/plans/'.$plan['id'], ['mission' => 'Nouvelle mission'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $copy = $this->postJson('/api/v1/strategy/plans/'.$plan['id'].'/new-version')
            ->assertCreated()
            ->assertJsonPath('version', 2)
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('supersedes_id', $plan['id'])
            ->json();

        $this->assertCount(1, $copy['goals']);
        $this->assertSame(2, StrategicPlan::query()->where('name', 'Plan 2026-2029')->count());
    }

    public function test_the_attendance_metric_resolves_from_the_register(): void
    {
        $user = $this->manager();
        $session = AttendanceSession::create([
            'class_id' => $this->classroom->id,
            'term_id' => $this->term->id,
            'session_date' => now()->toDateString(),
            'taken_by' => $user->id,
            'submitted_at' => now(),
        ]);

        // One record per student and session: three attended of four marked.
        foreach (['present', 'present', 'late', 'absent'] as $index => $status) {
            $student = Student::create([
                'student_number' => 'ST-METRIC-'.$index,
                'first_name' => 'Élève',
                'last_name' => 'Test',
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

            AttendanceRecord::create([
                'session_id' => $session->id,
                'student_id' => $student->id,
                'status' => $status,
                'marked_by' => $user->id,
            ]);
        }

        Sanctum::actingAs($user);

        $items = $this->getJson('/api/v1/strategy/metrics?term_id='.$this->term->id)
            ->assertOk()
            ->json('items');

        $attendance = collect($items)->firstWhere('key', 'attendance_rate');

        $this->assertSame(75.0, (float) $attendance['value']);
        $this->assertSame(4, $attendance['sample']);
    }

    public function test_progress_is_recorded_once_per_period_and_drives_the_review(): void
    {
        Sanctum::actingAs($this->manager());

        $plan = $this->postJson('/api/v1/strategy/plans', [
            'name' => 'Plan 2026-2029',
            'period_start' => '2026-09-01',
            'period_end' => '2029-06-30',
        ])->assertCreated()->json();

        $goal = $this->postJson('/api/v1/strategy/plans/'.$plan['id'].'/goals', [
            'title' => 'Atteindre 80 % de réussite',
            'metric' => 'pass_rate',
            'baseline' => 50,
            'target' => 100,
        ])->assertCreated()->json();

        $this->postJson('/api/v1/strategy/goals/'.$goal['id'].'/progress', [
            'period' => '2026-T2',
            'value' => 80,
            'note' => 'Relevé de fin de trimestre.',
        ])->assertCreated()
            ->assertJsonPath('percent', 60)
            ->assertJsonPath('status', 'at_risk');

        // The same period corrects the row instead of adding a second one.
        $this->postJson('/api/v1/strategy/goals/'.$goal['id'].'/progress', [
            'period' => '2026-T2',
            'value' => 90,
        ])->assertCreated()->assertJsonPath('percent', 80);

        $this->assertDatabaseCount('goal_progress', 1);

        $this->getJson('/api/v1/strategy/plans/'.$plan['id'].'/review?period=2026-T2')
            ->assertOk()
            ->assertJsonPath('goals.0.value', 90)
            ->assertJsonPath('goals.0.percent', 80)
            ->assertJsonPath('goals.0.recorded', true)
            ->assertJsonPath('goals.0.status', 'on_track');
    }

    public function test_an_unknown_metric_is_refused(): void
    {
        Sanctum::actingAs($this->manager());

        $plan = $this->postJson('/api/v1/strategy/plans', [
            'name' => 'Plan 2026-2029',
            'period_start' => '2026-09-01',
            'period_end' => '2029-06-30',
        ])->assertCreated()->json();

        $this->postJson('/api/v1/strategy/plans/'.$plan['id'].'/goals', [
            'title' => 'Objectif improvisé',
            'metric' => 'vibes',
            'target' => 10,
        ])->assertStatus(422)->assertJsonValidationErrors('metric');
    }
}
