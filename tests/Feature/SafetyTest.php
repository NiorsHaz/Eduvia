<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SafeguardingCheck;
use App\Models\SafetyIncident;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['safety.view', 'safety.manage', 'safety.safeguarding', 'staff.view'] as $permission) {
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

    private function staff(string $firstName = 'Tahina'): Staff
    {
        return Staff::create([
            'employee_number' => 'EMP-'.fake()->unique()->numberBetween(100, 999),
            'first_name' => $firstName,
            'last_name' => 'Rakotomalala',
            'position' => 'Enseignant',
            'staff_type' => 'teacher',
        ]);
    }

    public function test_guests_cannot_read_the_safety_register(): void
    {
        $this->getJson('/api/v1/safety/plans')->assertUnauthorized();
        $this->getJson('/api/v1/safety/incidents')->assertUnauthorized();
    }

    public function test_a_viewer_reads_the_lists_but_cannot_write(): void
    {
        Sanctum::actingAs($this->userWith('safety.view'));

        $this->getJson('/api/v1/safety/plans')->assertOk();
        $this->getJson('/api/v1/safety/drills')->assertOk();
        $this->getJson('/api/v1/safety/visitors')->assertOk();
        $this->getJson('/api/v1/safety/incidents')->assertOk();

        $this->postJson('/api/v1/safety/visitors', ['name' => 'X', 'purpose' => 'Livraison'])->assertForbidden();
        $this->postJson('/api/v1/safety/drills', ['type' => 'fire', 'held_at' => now()->toDateTimeString(), 'findings' => 'RàS'])->assertForbidden();
    }

    public function test_incident_detail_is_hidden_from_a_plain_viewer(): void
    {
        SafetyIncident::create([
            'type' => 'bullying',
            'severity' => 3,
            'occurred_at' => now()->subDay(),
            'description' => 'Harcèlement signalé en classe de seconde.',
            'actions_taken' => 'Entretiens avec les familles.',
            'status' => 'open',
        ]);

        Sanctum::actingAs($this->userWith('safety.view'));

        $this->getJson('/api/v1/safety/incidents')
            ->assertOk()
            ->assertJsonPath('0.detail', false)
            ->assertJsonMissingPath('0.description')
            ->assertJsonMissingPath('0.actions_taken')
            ->assertJsonPath('0.severity', 3);

        Sanctum::actingAs($this->userWith('safety.view', 'safety.safeguarding'));

        $this->getJson('/api/v1/safety/incidents')
            ->assertOk()
            ->assertJsonPath('0.detail', true)
            ->assertJsonPath('0.description', 'Harcèlement signalé en classe de seconde.')
            ->assertJsonPath('0.actions_taken', 'Entretiens avec les familles.');
    }

    public function test_the_check_register_needs_the_safeguarding_permission(): void
    {
        Sanctum::actingAs($this->userWith('safety.view', 'safety.manage'));

        $this->getJson('/api/v1/safety/checks')->assertForbidden();
        $this->postJson('/api/v1/safety/checks', ['staff_id' => $this->staff()->id, 'type' => 'criminal_record'])
            ->assertForbidden();
    }

    public function test_a_drill_is_recorded_with_findings_and_lands_on_the_school_calendar(): void
    {
        $year = AcademicYear::create([
            'name' => '2026-2027',
            'start_date' => today()->subMonths(3)->toDateString(),
            'end_date' => today()->addMonths(6)->toDateString(),
            'status' => 'active',
            'is_current' => true,
        ]);

        Sanctum::actingAs($this->userWith('safety.view', 'safety.manage'));

        // An exercise is written up, not merely scheduled.
        $this->postJson('/api/v1/safety/drills', ['type' => 'fire', 'held_at' => now()->toDateTimeString()])
            ->assertStatus(422)
            ->assertJsonValidationErrors('findings');

        $drill = $this->postJson('/api/v1/safety/drills', [
            'type' => 'fire',
            'held_at' => now()->setTime(10, 0)->toDateTimeString(),
            'duration_minutes' => 12,
            'participants' => 380,
            'findings' => 'Évacuation en 12 minutes, une sortie à dégager.',
        ])->assertCreated()->json();

        $this->assertDatabaseHas('drills', [
            'id' => $drill['id'],
            'type' => 'fire',
            'findings' => 'Évacuation en 12 minutes, une sortie à dégager.',
        ]);

        $this->assertDatabaseHas('calendar_periods', [
            'academic_year_id' => $year->id,
            'type' => 'drill',
            'start_date' => today()->toDateString(),
        ]);

        $this->getJson('/api/v1/safety/drills')
            ->assertOk()
            ->assertJsonPath('0.scheduled', false)
            ->assertJsonPath('0.duration_minutes', 12);
    }

    public function test_a_visit_is_open_until_the_front_desk_signs_it_out(): void
    {
        Sanctum::actingAs($this->userWith('safety.view', 'safety.manage'));

        $visitor = $this->postJson('/api/v1/safety/visitors', [
            'name' => 'Hery Randrianasolo',
            'organisation' => 'Ministère',
            'purpose' => 'Inspection',
            'host_staff_id' => $this->staff('Fara')->id,
        ])->assertCreated()->json();

        $this->assertDatabaseHas('visitors', ['id' => $visitor['id'], 'checked_out_at' => null]);

        $this->getJson('/api/v1/safety/visitors?status=open')
            ->assertOk()
            ->assertJsonPath('0.open', true)
            ->assertJsonPath('0.host', 'Fara Rakotomalala');

        $this->postJson('/api/v1/safety/visitors/'.$visitor['id'].'/signout')->assertOk();

        $this->assertNotNull(Visitor::findOrFail($visitor['id'])->checked_out_at);

        // A closed visit cannot be closed twice.
        $this->postJson('/api/v1/safety/visitors/'.$visitor['id'].'/signout')->assertStatus(422);

        $this->getJson('/api/v1/safety/visitors?status=open')->assertOk()->assertJsonCount(0);
    }

    public function test_an_expired_or_missing_check_is_flagged_on_the_staff_list(): void
    {
        $clean = $this->staff('Soa');
        $lapsed = $this->staff('Miora');

        foreach (SafeguardingCheck::MANDATORY as $type) {
            SafeguardingCheck::create([
                'staff_id' => $clean->id,
                'type' => $type,
                'checked_on' => today()->subYear()->toDateString(),
                'expires_on' => today()->addYear()->toDateString(),
            ]);

            SafeguardingCheck::create([
                'staff_id' => $lapsed->id,
                'type' => $type,
                'checked_on' => today()->subYears(2)->toDateString(),
                'expires_on' => today()->subMonth()->toDateString(),
            ]);
        }

        Sanctum::actingAs($this->userWith('staff.view'));

        $rows = collect($this->getJson('/api/v1/staff')->assertOk()->json('data'))->keyBy('id');

        $this->assertTrue($rows[$clean->id]['safeguarding']['ok']);
        $this->assertFalse($rows[$lapsed->id]['safeguarding']['ok']);
        $this->assertContains('criminal_record', $rows[$lapsed->id]['safeguarding']['expired']);
    }

    public function test_a_staff_member_without_a_record_is_missing_the_mandatory_checks(): void
    {
        $staff = $this->staff('Lova');

        Sanctum::actingAs($this->userWith('safety.view', 'safety.safeguarding'));

        $this->postJson('/api/v1/safety/checks', [
            'staff_id' => $staff->id,
            'type' => 'criminal_record',
            'checked_on' => today()->toDateString(),
            'expires_on' => today()->addYears(3)->toDateString(),
        ])->assertCreated();

        $this->getJson('/api/v1/safety/checks')
            ->assertOk()
            ->assertJsonPath('0.staff_name', 'Lova Rakotomalala')
            ->assertJsonPath('0.expired', false);

        Sanctum::actingAs($this->userWith('staff.view'));
        $row = collect($this->getJson('/api/v1/staff')->json('data'))->firstWhere('id', $staff->id);

        $this->assertSame(['child_protection'], $row['safeguarding']['missing']);
        $this->assertFalse($row['safeguarding']['ok']);
    }
}
