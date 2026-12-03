<?php

namespace Tests\Feature;

use App\Jobs\SendMessageJob;
use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\FeeCategory;
use App\Models\Guardian;
use App\Models\Level;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\ReminderLog;
use App\Models\ReminderSchedule;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CommunicationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['comms.view', 'comms.send', 'announcements.manage'] as $permission) {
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

    private function template(array $overrides = []): MessageTemplate
    {
        return MessageTemplate::create($overrides + [
            'key' => 'announcement',
            'channel' => 'portal',
            'locale' => 'fr',
            'subject' => '{{ title }}',
            'body' => "{{ title }}\n\n{{ body }}",
            'is_approved' => true,
        ]);
    }

    private function classWithGuardian(): array
    {
        $year = AcademicYear::create([
            'name' => '2026-2027',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonths(10)->toDateString(),
            'status' => 'active',
            'is_current' => true,
        ]);
        $level = Level::create(['code' => '6E', 'name' => 'Sixième', 'cycle' => 'secondary', 'sort_order' => 1]);
        $classroom = Classroom::create([
            'academic_year_id' => $year->id,
            'level_id' => $level->id,
            'name' => 'A',
            'capacity' => 40,
        ]);
        $student = Student::create([
            'first_name' => 'Jean',
            'last_name' => 'Test',
            'student_number' => 'ST-COM-1',
            'date_of_birth' => '2012-01-01',
            'status' => 'enrolled',
        ]);
        Enrollment::create([
            'student_id' => $student->id,
            'class_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'start_date' => now()->toDateString(),
            'status' => 'active',
        ]);
        $guardian = Guardian::create([
            'first_name' => 'Parent',
            'last_name' => 'Test',
            'phone' => '0340000000',
            'email' => 'parent@example.mg',
        ]);
        StudentGuardian::create([
            'student_id' => $student->id,
            'guardian_id' => $guardian->id,
            'relationship' => 'parent',
            'is_primary_contact' => true,
            'verified_at' => now(),
        ]);

        return [$classroom, $guardian];
    }

    public function test_guests_cannot_read_the_outbox(): void
    {
        $this->getJson('/api/v1/comms/outbox')->assertUnauthorized();
    }

    public function test_a_viewer_reads_but_cannot_send(): void
    {
        Sanctum::actingAs($this->userWith('comms.view'));

        $this->getJson('/api/v1/comms/templates')->assertOk();

        $this->postJson('/api/v1/comms/announcements', [
            'title' => 'Test',
            'body' => 'Test',
            'audience_type' => 'class',
            'audience_ref' => '1',
        ])->assertForbidden();
    }

    public function test_an_announcement_to_a_class_creates_one_message_per_guardian(): void
    {
        Queue::fake();
        $this->template();
        [$classroom, $guardian] = $this->classWithGuardian();

        Sanctum::actingAs($this->userWith('comms.view', 'announcements.manage'));

        $this->postJson('/api/v1/comms/announcements', [
            'title' => 'Réunion des parents',
            'body' => 'Samedi à 9h.',
            'channel' => 'portal',
            'audience_type' => 'class',
            'audience_ref' => (string) $classroom->id,
        ])->assertCreated()->assertJsonPath('recipients', 1);

        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseHas('messages', [
            'recipient_type' => 'guardian',
            'recipient_id' => $guardian->id,
            'status' => 'queued',
            'template_key' => 'announcement',
        ]);
        Queue::assertPushed(SendMessageJob::class, 1);
    }

    public function test_nothing_is_sent_without_an_approved_template(): void
    {
        Queue::fake();
        [$classroom] = $this->classWithGuardian();
        $this->template(['is_approved' => false]);

        Sanctum::actingAs($this->userWith('comms.view', 'announcements.manage'));

        $this->postJson('/api/v1/comms/announcements', [
            'title' => 'Réunion',
            'body' => 'Samedi.',
            'audience_type' => 'class',
            'audience_ref' => (string) $classroom->id,
        ])->assertStatus(422);

        $this->assertDatabaseCount('messages', 0);
        Queue::assertNothingPushed();
    }

    public function test_a_failed_send_is_retried_without_creating_a_second_row(): void
    {
        Queue::fake();

        $message = Message::create([
            'channel' => 'portal',
            'recipient_type' => 'guardian',
            'recipient_id' => 1,
            'template_key' => 'announcement',
            'body' => 'Message de test',
            'status' => 'failed',
            'attempts' => 3,
            'error' => 'Passerelle indisponible.',
        ]);

        Sanctum::actingAs($this->userWith('comms.view', 'comms.send'));

        $this->postJson('/api/v1/comms/messages/'.$message->id.'/retry')
            ->assertOk()
            ->assertJsonPath('status', 'queued');

        $this->assertDatabaseCount('messages', 1);
        $this->assertNull($message->fresh()->error);
        Queue::assertPushed(SendMessageJob::class, 1);
    }

    public function test_due_fee_reminders_are_queued_once_per_guardian(): void
    {
        Queue::fake();
        [, $guardian] = $this->classWithGuardian();
        StudentGuardian::query()->update(['can_view_finance' => true]);

        $student = Student::query()->firstOrFail();
        $category = FeeCategory::create(['code' => 'tuition', 'name' => 'Scolarité', 'is_active' => true]);
        $charge = Charge::create([
            'student_id' => $student->id,
            'academic_year_id' => AcademicYear::query()->value('id'),
            'fee_category_id' => $category->id,
            'description' => 'Scolarité trimestre 1',
            'amount' => 200000,
            'due_date' => today()->addDays(5)->toDateString(),
            'status' => 'open',
        ]);

        $this->template([
            'key' => 'invoice_reminder',
            'body' => 'Bonjour {{ guardian }}, solde de {{ amount }} Ar.',
            'subject' => 'Rappel',
        ]);
        ReminderSchedule::create([
            'name' => 'Rappel avant échéance',
            'trigger_basis' => 'before_due',
            'offset_days' => 5,
            'max_repeats' => 1,
            'channels' => ['portal'],
            'template_key' => 'invoice_reminder',
            'min_outstanding' => 1,
            'is_active' => true,
        ]);

        $this->artisan('comms:dispatch')->assertExitCode(0);
        $this->artisan('comms:dispatch')->assertExitCode(0);

        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseHas('messages', [
            'recipient_type' => 'guardian',
            'recipient_id' => $guardian->id,
            'body' => 'Bonjour Parent Test, solde de 200 000 Ar.',
        ]);
        $this->assertSame('queued', ReminderLog::query()->firstOrFail()->status);
        $this->assertSame($charge->id, ReminderLog::query()->value('charge_id'));
    }

    public function test_editing_an_approved_template_revokes_its_approval(): void
    {
        $template = $this->template();

        Sanctum::actingAs($this->userWith('comms.view', 'comms.send'));

        $this->putJson('/api/v1/comms/templates/'.$template->id, ['body' => 'Nouveau texte {{ title }}'])
            ->assertOk()
            ->assertJsonPath('is_approved', false);
    }
}
