<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\DisciplineCategory;
use App\Models\DisciplineIncident;
use App\Models\Enrollment;
use App\Models\EquityFlag;
use App\Models\Level;
use App\Models\Student;
use App\Models\StudentCategory;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class EquityTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year;

    private Classroom $classroom;

    private Term $term;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['equity.view', 'equity.manage'] as $permission) {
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

    private function viewer(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->givePermissionTo(['equity.view', 'equity.manage']);

        return $user;
    }

    private function enroll(int $count, string $gender, string $prefix = 'EQ'): array
    {
        $students = [];

        for ($index = 1; $index <= $count; $index++) {
            $student = Student::create([
                'student_number' => $prefix.'-'.$gender.'-'.$index,
                'first_name' => 'Élève',
                'last_name' => 'Anonyme',
                'gender' => $gender,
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

            $students[] = $student;
        }

        return $students;
    }

    private function markAllPresent(array $students, User $user): void
    {
        $session = AttendanceSession::create([
            'class_id' => $this->classroom->id,
            'term_id' => $this->term->id,
            'session_date' => now()->toDateString(),
            'taken_by' => $user->id,
            'submitted_at' => now(),
        ]);

        foreach ($students as $student) {
            AttendanceRecord::create([
                'session_id' => $session->id,
                'student_id' => $student->id,
                'status' => 'present',
                'marked_by' => $user->id,
            ]);
        }
    }

    public function test_guests_cannot_reach_the_equity_report(): void
    {
        $this->getJson('/api/v1/equity/report')->assertUnauthorized();
    }

    public function test_a_group_of_four_is_suppressed_even_when_its_records_exist(): void
    {
        $user = $this->viewer();
        $girls = $this->enroll(4, 'female', 'F');
        $boys = $this->enroll(6, 'male', 'M');
        $this->markAllPresent(array_merge($girls, $boys), $user);

        Sanctum::actingAs($user);

        $report = $this->getJson('/api/v1/equity/report?dimension=gender&term_id='.$this->term->id)
            ->assertOk()
            ->json();

        $female = collect($report['groups'])->firstWhere('key', 'female');
        $male = collect($report['groups'])->firstWhere('key', 'male');

        $this->assertTrue($female['suppressed']);
        $this->assertNull($female['metrics']['attendance']['value']);
        $this->assertSame(4, $female['students']);

        $this->assertFalse($male['suppressed']);
        $this->assertSame(100.0, (float) $male['metrics']['attendance']['value']);
    }

    public function test_a_gap_alert_carries_both_rates_and_their_counts(): void
    {
        $user = $this->viewer();
        $girls = $this->enroll(5, 'female', 'F');
        $this->enroll(5, 'male', 'M');

        $category = DisciplineCategory::create([
            'name' => 'Perturbation',
            'severity' => 2,
            'allowed_consequences' => ['conversation'],
        ]);

        foreach ($girls as $student) {
            DisciplineIncident::create([
                'student_id' => $student->id,
                'discipline_category_id' => $category->id,
                'occurred_at' => now(),
                'description' => 'Incident de test.',
                'status' => 'open',
                'term_id' => $this->term->id,
            ]);
        }

        Sanctum::actingAs($user);

        $report = $this->getJson('/api/v1/equity/report?dimension=gender&term_id='.$this->term->id)
            ->assertOk()
            ->json();

        $alert = collect($report['alerts'])->firstWhere('metric', 'discipline');

        $this->assertNotNull($alert);
        $this->assertSame('Filles', $alert['group']);
        $this->assertSame(100.0, (float) $alert['group_value']);
        $this->assertSame(50.0, (float) $alert['reference_value']);
        $this->assertSame(5, (int) $alert['group_numerator']);
        $this->assertSame(5, (int) $alert['group_denominator']);
        $this->assertSame(10, (int) $alert['reference_denominator']);
    }

    public function test_the_export_has_no_identifying_columns_and_is_audited(): void
    {
        $user = $this->viewer();
        $this->enroll(5, 'female', 'F');
        $this->enroll(5, 'male', 'M');

        Sanctum::actingAs($user);

        $response = $this->get('/api/v1/equity/export?dimension=gender&term_id='.$this->term->id)
            ->assertOk();

        $csv = $response->streamedContent();

        $this->assertStringContainsString('Groupe', $csv);
        $this->assertStringContainsString('Filles', $csv);
        $this->assertStringNotContainsString('Élève', $csv);
        $this->assertStringNotContainsString('Anonyme', $csv);
        $this->assertStringNotContainsString('Matricule', $csv);

        $activity = DB::table('activity_log')->where('description', 'equity.report.exported')->first();

        $this->assertNotNull($activity);
        $this->assertSame('equity', $activity->log_name);
        $this->assertSame($user->id, (int) $activity->causer_id);

        $properties = json_decode($activity->properties, true);
        $this->assertSame($user->id, (int) $properties['user_id']);
        $this->assertSame($user->name, $properties['user_name']);
        $this->assertNotEmpty($properties['exported_at']);
        $this->assertStringNotContainsString('Anonyme', $activity->properties);
    }

    public function test_a_flag_is_recorded_without_touching_the_fee_category(): void
    {
        $user = $this->viewer();
        $category = StudentCategory::create(['code' => 'STD', 'name' => 'Standard']);
        $student = $this->enroll(1, 'female', 'F')[0];
        $student->update(['student_category_id' => $category->id]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/equity/flags', [
            'student_id' => $student->id,
            'type' => 'financial_hardship',
            'note' => 'Dossier social en cours.',
        ])->assertCreated()->assertJsonPath('type_label', 'Difficultés financières');

        $this->assertSame($category->id, $student->fresh()->student_category_id);
        $this->assertSame(1, EquityFlag::query()->where('student_id', $student->id)->count());

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'equity',
            'description' => 'equity_flag.recorded',
        ]);
    }
}
