<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Asset;
use App\Models\Room;
use App\Models\School;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FacilitiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['facilities.view', 'facilities.manage', 'compliance.view', 'academics.view', 'dashboard.view'] as $permission) {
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
            'position' => 'Agent de maintenance',
            'staff_type' => 'support',
        ]);
    }

    private function room(string $name = 'Salle 101', int $capacity = 40): Room
    {
        return Room::create([
            'name' => $name,
            'room_type' => 'classroom',
            'capacity' => $capacity,
            'is_active' => true,
        ]);
    }

    public function test_guests_cannot_read_the_facility_register(): void
    {
        $this->getJson('/api/v1/facilities/work-orders')->assertUnauthorized();
        $this->getJson('/api/v1/facilities/assets')->assertUnauthorized();
    }

    public function test_a_viewer_reads_the_lists_but_cannot_raise_work(): void
    {
        Sanctum::actingAs($this->userWith('facilities.view'));

        $this->getJson('/api/v1/facilities/work-orders')->assertOk();
        $this->getJson('/api/v1/facilities/maintenance')->assertOk();
        $this->getJson('/api/v1/facilities/inspections')->assertOk();
        $this->getJson('/api/v1/facilities/assets')->assertOk();
        $this->getJson('/api/v1/facilities/utilisation')->assertOk();

        $this->postJson('/api/v1/facilities/work-orders', [
            'title' => 'Néons cassés',
            'category' => 'electrical',
            'room_id' => $this->room()->id,
        ])->assertForbidden();
    }

    public function test_a_work_order_has_to_raise_a_room_or_a_building(): void
    {
        Sanctum::actingAs($this->userWith('facilities.view', 'facilities.manage'));

        $this->postJson('/api/v1/facilities/work-orders', [
            'title' => 'Quelque part dans l’école',
            'category' => 'repair',
        ])->assertStatus(422)->assertJsonValidationErrors('room_id');
    }

    public function test_a_work_order_moves_one_step_at_a_time_with_a_note_for_each_close(): void
    {
        Sanctum::actingAs($this->userWith('facilities.view', 'facilities.manage'));

        $order = $this->postJson('/api/v1/facilities/work-orders', [
            'title' => 'Remplacer les néons de la salle 102',
            'category' => 'electrical',
            'priority' => 'normal',
            'room_id' => $this->room()->id,
            'due_on' => today()->addDays(5)->toDateString(),
        ])->assertCreated()->assertJsonPath('status', 'open')->json();

        $transition = fn (array $data) => $this->postJson('/api/v1/facilities/work-orders/'.$order['id'].'/transition', $data);

        // No skipping ahead, and no assignment without a tradesperson.
        $transition(['to' => 'verified'])->assertStatus(422)->assertJsonValidationErrors('to');
        $transition(['to' => 'assigned'])->assertStatus(422)->assertJsonValidationErrors('assigned_staff_id');

        $transition(['to' => 'assigned', 'assigned_staff_id' => $this->staff()->id])
            ->assertOk()->assertJsonPath('status', 'assigned')->assertJsonPath('assigned_staff', 'Tahina Rakotomalala');

        $transition(['to' => 'in_progress'])->assertOk()->assertJsonPath('status', 'in_progress');

        // The work cannot be declared done without saying what was done.
        $transition(['to' => 'done'])->assertStatus(422)->assertJsonValidationErrors('completion_note');
        $transition(['to' => 'done', 'completion_note' => 'Trois néons remplacés.'])
            ->assertOk()->assertJsonPath('status', 'done');

        // And it cannot be signed off without a verification note.
        $transition(['to' => 'verified'])->assertStatus(422)->assertJsonValidationErrors('verification_note');
        $transition(['to' => 'verified', 'verification_note' => 'Éclairage vérifié par le chef de travaux.'])
            ->assertOk()
            ->assertJsonPath('status', 'verified')
            ->assertJsonPath('next_status', null);

        $this->assertDatabaseHas('work_orders', ['id' => $order['id'], 'status' => 'verified']);
        $this->assertNotNull(DB::table('work_orders')->where('id', $order['id'])->value('closed_at'));

        // One audit row per step: raised, then four transitions.
        $this->assertSame(4, DB::table('activity_log')->where('description', 'work_order.transitioned')->count());
        $this->assertDatabaseHas('activity_log', ['description' => 'work_order.raised']);
    }

    public function test_an_overdue_order_is_escalated_once_and_shown_as_overdue(): void
    {
        Sanctum::actingAs($this->userWith('facilities.view', 'facilities.manage'));

        $this->postJson('/api/v1/facilities/work-orders', [
            'title' => 'Fuite sous le lavabo',
            'category' => 'plumbing',
            'priority' => 'normal',
            'room_id' => $this->room()->id,
            'due_on' => today()->subDays(2)->toDateString(),
        ])->assertCreated()->assertJsonPath('priority', 'normal');

        $rows = $this->getJson('/api/v1/facilities/work-orders')
            ->assertOk()
            ->assertJsonPath('0.priority', 'urgent')
            ->assertJsonPath('0.overdue', true)
            ->assertJsonPath('0.days_overdue', 2)
            ->json();

        $this->assertSame('urgent', $rows[0]['priority']);

        // Reading the register again does not re-escalate or duplicate the audit row.
        $this->getJson('/api/v1/facilities/work-orders')->assertOk();
        $this->assertSame(1, DB::table('activity_log')->where('description', 'work_order.escalated')->count());
    }

    public function test_room_utilisation_compares_the_timetable_to_the_teaching_week(): void
    {
        $year = AcademicYear::create([
            'name' => '2026-2027',
            'start_date' => today()->subMonths(3)->toDateString(),
            'end_date' => today()->addMonths(6)->toDateString(),
            'status' => 'active',
            'is_current' => true,
        ]);

        $room = $this->room('Salle 204', 30);
        $schoolId = School::query()->value('id');
        $levelId = DB::table('levels')->insertGetId(['school_id' => $schoolId, 'code' => '6E', 'name' => 'Sixième', 'sort_order' => 1]);
        $classId = DB::table('classes')->insertGetId([
            'school_id' => $schoolId,
            'academic_year_id' => $year->id,
            'level_id' => $levelId,
            'name' => 'A',
            'capacity' => 40,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $subjectId = DB::table('subjects')->insertGetId(['school_id' => $schoolId, 'code' => 'MATH', 'name' => 'Mathématiques']);
        $staff = $this->staff();

        foreach ([['08:00:00', '10:00:00'], ['10:00:00', '11:00:00']] as [$start, $end]) {
            DB::table('timetable_entries')->insert([
                'school_id' => School::query()->value('id'),
                'academic_year_id' => $year->id,
                'class_id' => $classId,
                'subject_id' => $subjectId,
                'staff_id' => $staff->id,
                'room_id' => $room->id,
                'day_of_week' => 1,
                'start_time' => $start,
                'end_time' => $end,
                'valid_from' => today()->startOfYear()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Sanctum::actingAs($this->userWith('facilities.view'));

        $row = collect($this->getJson('/api/v1/facilities/utilisation')->assertOk()->json('items'))
            ->firstWhere('room_id', $room->id);

        $this->assertSame(180, $row['booked_minutes']);
        $this->assertEquals(3, $row['booked_hours']);
        $this->assertSame(8, $row['utilisation_percent']);
        $this->assertSame(90, $row['seat_hours']);
        $this->assertSame(30, $row['capacity']);
    }

    public function test_an_inspection_with_a_next_due_date_lands_on_the_compliance_calendar(): void
    {
        Sanctum::actingAs($this->userWith('facilities.view', 'facilities.manage'));

        $inspection = $this->postJson('/api/v1/facilities/inspections', [
            'type' => 'electrical',
            'authority' => 'Installateur agréé',
            'inspected_on' => today()->subDays(10)->toDateString(),
            'findings' => 'Tableau conforme.',
            'next_due_on' => today()->addDays(90)->toDateString(),
        ])->assertCreated()->json();

        $this->assertNotNull($inspection['compliance_item_id']);
        $this->assertDatabaseHas('compliance_items', [
            'id' => $inspection['compliance_item_id'],
            'due_on' => today()->addDays(90)->toDateString(),
            'status' => 'pending',
        ]);

        Sanctum::actingAs($this->userWith('compliance.view'));

        $item = collect($this->getJson('/api/v1/compliance/calendar')->assertOk()->json('items'))
            ->firstWhere('id', $inspection['compliance_item_id']);

        $this->assertNotNull($item);
        $this->assertSame(today()->addDays(90)->toDateString(), $item['due_on']);

        // An inspection without a next date does not invent a compliance obligation.
        Sanctum::actingAs($this->userWith('facilities.view', 'facilities.manage'));

        $without = $this->postJson('/api/v1/facilities/inspections', [
            'type' => 'water',
            'inspected_on' => today()->toDateString(),
        ])->assertCreated()->json();

        $this->assertNull($without['compliance_item_id']);
    }

    public function test_preventive_tasks_and_assets_are_managed_with_their_own_fields(): void
    {
        Sanctum::actingAs($this->userWith('facilities.view', 'facilities.manage'));
        $staff = $this->staff('Soa');
        $room = $this->room();

        $task = $this->postJson('/api/v1/facilities/maintenance', [
            'title' => 'Contrôle du groupe électrogène',
            'asset_type' => 'generator',
            'frequency' => 'monthly',
            'next_due_on' => today()->addDays(5)->toDateString(),
            'assigned_staff_id' => $staff->id,
        ])->assertCreated()->json();

        $this->putJson('/api/v1/facilities/maintenance/'.$task['id'], ['is_active' => false])->assertOk();
        $this->assertDatabaseHas('maintenance_tasks', ['id' => $task['id'], 'is_active' => false]);

        $asset = $this->postJson('/api/v1/facilities/assets', [
            'tag' => 'INV-0100',
            'name' => 'Vidéoprojecteur',
            'category' => 'device',
            'room_id' => $room->id,
            'assigned_to_staff_id' => $staff->id,
        ])->assertCreated()->json();

        // A tag is unique across the inventory.
        $this->postJson('/api/v1/facilities/assets', [
            'tag' => 'INV-0100',
            'name' => 'Doublon',
            'category' => 'device',
        ])->assertStatus(422)->assertJsonValidationErrors('tag');

        $this->putJson('/api/v1/facilities/assets/'.$asset['id'], [
            'tag' => 'INV-0100',
            'name' => 'Vidéoprojecteur',
            'category' => 'device',
            'status' => 'in_repair',
        ])->assertOk();

        $this->assertSame('in_repair', Asset::findOrFail($asset['id'])->status);
        $this->assertDatabaseHas('activity_log', ['description' => 'asset.updated']);
    }

    public function test_the_dashboard_shows_open_work_orders_to_a_facility_reader(): void
    {
        Sanctum::actingAs($this->userWith('facilities.view', 'facilities.manage', 'dashboard.view'));

        $this->postJson('/api/v1/facilities/work-orders', [
            'title' => 'Portail arrière bloqué',
            'category' => 'repair',
            'priority' => 'urgent',
            'room_id' => $this->room()->id,
            'due_on' => today()->addDays(2)->toDateString(),
        ])->assertCreated();

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('facilities.open_orders', 1)
            ->assertJsonPath('facilities.overdue_orders', 0);
    }
}
