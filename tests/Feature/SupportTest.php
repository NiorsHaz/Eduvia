<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Services\SupportPlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SupportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['support.view', 'support.manage', 'support.confidential', 'students.medical', 'dashboard.view'] as $permission) {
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

    private function student(string $number = 'STU-900'): Student
    {
        return Student::create([
            'student_number' => $number,
            'first_name' => 'Lova',
            'last_name' => 'Rakoto',
            'date_of_birth' => '2012-03-04',
        ]);
    }

    private function plan(Student $student, array $overrides = []): array
    {
        return array_merge([
            'student_id' => $student->id,
            'type' => 'iep',
            'status' => 'active',
            'started_on' => today()->subDays(60)->toDateString(),
            'review_on' => today()->addDays(7)->toDateString(),
            'owner_staff_id' => null,
        ], $overrides);
    }

    public function test_guests_cannot_read_support_plans(): void
    {
        $this->getJson('/api/v1/support/plans')->assertUnauthorized();
        $this->getJson('/api/v1/support/reviews')->assertUnauthorized();
    }

    public function test_a_viewer_reads_but_cannot_write_plans(): void
    {
        Sanctum::actingAs($this->userWith('support.manage'));
        $student = $this->student();
        $plan = $this->postJson('/api/v1/support/plans', $this->plan($student))->assertCreated()->json();

        Sanctum::actingAs($this->userWith('support.view'));

        $this->getJson('/api/v1/support/plans')->assertOk()->assertJsonPath('data.0.id', $plan['id']);
        $this->postJson('/api/v1/support/plans', $this->plan($student))->assertForbidden();
        $this->postJson('/api/v1/support/plans/'.$plan['id'].'/accommodations', ['type' => 'reader'])->assertForbidden();
    }

    public function test_confidential_notes_need_the_confidential_permission(): void
    {
        $student = $this->student();

        Sanctum::actingAs($this->userWith('support.view', 'support.manage'));

        // A manager without the confidential permission cannot even submit notes.
        $plan = $this->postJson('/api/v1/support/plans', $this->plan($student, [
            'confidential_notes' => 'Diagnostic réservé.',
        ]))->assertCreated()->json();

        $this->assertNull($plan['confidential_notes'] ?? null);
        $this->getJson('/api/v1/support/plans/'.$plan['id'])
            ->assertOk()
            ->assertJsonPath('confidential_notes', null);

        Sanctum::actingAs($this->userWith('support.view', 'support.manage', 'support.confidential'));
        $this->getJson('/api/v1/support/plans/'.$plan['id'])
            ->assertOk()
            ->assertJsonPath('confidential_notes', null);

        // The holder writes and reads it back, and the audit keeps no copy.
        $this->putJson('/api/v1/support/plans/'.$plan['id'], ['confidential_notes' => 'Diagnostic réservé.'])
            ->assertOk()
            ->assertJsonPath('confidential_notes', 'Diagnostic réservé.');

        $this->assertStringNotContainsString('Diagnostic réservé.', json_encode(
            \Spatie\Activitylog\Models\Activity::where('description', 'support_plan.updated')->pluck('properties')->all()
        ));
    }

    public function test_the_counselling_session_list_needs_the_confidential_permission(): void
    {
        $student = $this->student();

        Sanctum::actingAs($this->userWith('support.view', 'support.manage', 'support.confidential'));
        $session = $this->postJson('/api/v1/support/sessions', [
            'student_id' => $student->id,
            'held_at' => today()->subDays(3)->toDateString(),
            'topic' => 'Anxiété avant les examens',
            'confidential_summary' => 'Suivi hebdomadaire, progrès réguliers.',
        ])->assertCreated()->json();

        $this->getJson('/api/v1/support/sessions')
            ->assertOk()
            ->assertJsonPath('data.0.id', $session['id'])
            ->assertJsonPath('data.0.confidential_summary', 'Suivi hebdomadaire, progrès réguliers.');

        // Without the confidential permission, not even the student being
        // followed is listed.
        Sanctum::actingAs($this->userWith('support.view'));
        $this->getJson('/api/v1/support/sessions')->assertForbidden();
    }

    public function test_only_active_plans_expose_accommodations_to_teachers(): void
    {
        $student = $this->student();

        Sanctum::actingAs($this->userWith('support.view', 'support.manage'));
        $plan = $this->postJson('/api/v1/support/plans', $this->plan($student))->assertCreated()->json();
        $accommodation = $this->postJson('/api/v1/support/plans/'.$plan['id'].'/accommodations', [
            'type' => 'extended_time', 'applies_to' => 'exams',
        ])->assertCreated()->json();

        $this->postJson('/api/v1/support/plans/'.$plan['id'].'/accommodations', [
            'type' => 'extended_time', 'applies_to' => 'exams',
        ])->assertStatus(422);

        $service = app(SupportPlanService::class);
        $map = $service->accommodations([$student->id]);

        // Types and scope only: nothing about the plan itself leaves the service.
        $this->assertSame([['type' => 'extended_time', 'applies_to' => 'exams']], $map[$student->id]);
        $this->assertTrue($service->hasActiveAccommodations($student->id));

        // Closing the plan withdraws the accommodation from the teaching screens.
        $this->putJson('/api/v1/support/plans/'.$plan['id'], ['status' => 'closed'])->assertOk();
        $this->assertSame([], $service->accommodations([$student->id]));
        $this->assertFalse($service->hasActiveAccommodations($student->id));

        $this->deleteJson('/api/v1/support/accommodations/'.$accommodation['id'])->assertNoContent();
        $this->assertDatabaseCount('support_accommodations', 0);
    }

    public function test_reviews_due_lists_plans_inside_the_window(): void
    {
        Sanctum::actingAs($this->userWith('support.view', 'support.manage'));

        $soon = $this->student('STU-901');
        $late = $this->student('STU-902');
        $later = $this->student('STU-903');

        $this->postJson('/api/v1/support/plans', $this->plan($soon, ['review_on' => today()->addDays(9)->toDateString()]))->assertCreated();
        $this->postJson('/api/v1/support/plans', $this->plan($late, ['review_on' => today()->addDays(2)->toDateString()]))->assertCreated();
        $this->postJson('/api/v1/support/plans', $this->plan($later, ['review_on' => today()->addDays(60)->toDateString()]))->assertCreated();
        // A draft has no review obligation yet.
        $this->postJson('/api/v1/support/plans', $this->plan($later, ['status' => 'draft', 'review_on' => today()->addDays(1)->toDateString()]))->assertCreated();

        $reviews = $this->getJson('/api/v1/support/reviews?days=14')->assertOk()->json();

        $this->assertSame(2, $reviews['count']);
        // Sorted by the earliest review first.
        $this->assertSame($late->student_number, $reviews['items'][0]['student_number']);
        $this->assertSame($soon->student_number, $reviews['items'][1]['student_number']);
    }

    public function test_goals_track_progress(): void
    {
        Sanctum::actingAs($this->userWith('support.view', 'support.manage'));
        $plan = $this->postJson('/api/v1/support/plans', $this->plan($this->student()))->assertCreated()->json();

        $goal = $this->postJson('/api/v1/support/plans/'.$plan['id'].'/goals', [
            'description' => 'Lire un texte de 300 mots',
            'target' => '5 erreurs max',
        ])->assertCreated()->assertJsonPath('progress', 0)->json();

        $this->putJson('/api/v1/support/goals/'.$goal['id'], ['progress' => 60])
            ->assertOk()
            ->assertJsonPath('progress', 60);

        $this->putJson('/api/v1/support/goals/'.$goal['id'], ['progress' => 140])->assertStatus(422);
    }

    public function test_a_referral_records_its_outcome_when_it_closes(): void
    {
        Sanctum::actingAs($this->userWith('support.view', 'support.manage'));
        $student = $this->student();

        $referral = $this->postJson('/api/v1/support/referrals', [
            'student_id' => $student->id,
            'service' => 'psychology',
            'external_contact' => 'CMP Ambatobe',
            'referred_on' => today()->subDays(10)->toDateString(),
        ])->assertCreated()->assertJsonPath('status', 'open')->json();

        // Closing without an outcome is refused.
        $this->postJson('/api/v1/support/referrals/'.$referral['id'].'/close', ['status' => 'closed'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('outcome');

        $this->postJson('/api/v1/support/referrals/'.$referral['id'].'/close', [
            'status' => 'closed',
            'outcome' => 'Bilan réalisé, suivi mensuel maintenu.',
        ])->assertOk()->assertJsonPath('status', 'closed');

        $this->assertDatabaseHas('referrals', [
            'id' => $referral['id'],
            'status' => 'closed',
            'outcome' => 'Bilan réalisé, suivi mensuel maintenu.',
        ]);
    }

    public function test_health_entries_keep_the_medical_permission(): void
    {
        $student = $this->student();

        Sanctum::actingAs($this->userWith('support.view', 'support.manage'));

        $immunization = [
            'student_id' => $student->id,
            'vaccine' => 'DTC',
            'dose' => 'Rappel',
            'administered_on' => today()->subDays(400)->toDateString(),
            'provider' => 'Centre de santé',
        ];

        $this->postJson('/api/v1/support/immunizations', $immunization)->assertForbidden();

        Sanctum::actingAs($this->userWith('students.medical'));

        $this->postJson('/api/v1/support/immunizations', $immunization)->assertCreated();
        $this->getJson('/api/v1/support/immunizations?student_id='.$student->id)
            ->assertOk()
            ->assertJsonPath('0.vaccine', 'DTC');

        $this->postJson('/api/v1/support/medications', [
            'student_id' => $student->id,
            'medication' => 'Paracétamol',
            'dose' => '500 mg',
            'given_at' => now()->subDay()->toDateTimeString(),
        ])->assertCreated();

        $this->getJson('/api/v1/support/medications?student_id='.$student->id)
            ->assertOk()
            ->assertJsonPath('0.medication', 'Paracétamol');
    }

    public function test_the_dashboard_support_tile_needs_the_permission(): void
    {
        Sanctum::actingAs($this->userWith('support.view', 'support.manage'));
        $this->postJson('/api/v1/support/plans', $this->plan($this->student(), [
            'review_on' => today()->addDays(5)->toDateString(),
        ]))->assertCreated();

        Sanctum::actingAs($this->userWith('dashboard.view', 'support.view'));
        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('support.active_plans', 1)
            ->assertJsonPath('support.reviews_due', 1);

        Sanctum::actingAs($this->userWith('dashboard.view'));
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('support', null);
    }
}
