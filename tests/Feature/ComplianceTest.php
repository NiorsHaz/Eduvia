<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['compliance.view', 'compliance.manage', 'dashboard.view'] as $permission) {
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

    private function policy(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Règlement intérieur des élèves',
            'category' => 'academic',
            'owner_staff_id' => null,
            'review_due_on' => today()->addDays(90)->toDateString(),
            'status' => 'draft',
        ], $overrides);
    }

    private function complianceItem(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Inspection sanitaire',
            'authority' => 'Ministère de la Santé',
            'due_on' => today()->addDays(10)->toDateString(),
            'recurrence' => 'annual',
            'owner_staff_id' => null,
            'status' => 'pending',
            'completed_on' => null,
            'notes' => null,
        ], $overrides);
    }

    public function test_guests_cannot_read_compliance(): void
    {
        $this->getJson('/api/v1/policies')->assertUnauthorized();
        $this->getJson('/api/v1/compliance/calendar')->assertUnauthorized();
    }

    public function test_a_viewer_reads_but_cannot_create_or_approve(): void
    {
        Sanctum::actingAs($this->userWith('compliance.manage'));
        $policy = $this->postJson('/api/v1/policies', $this->policy())->assertCreated()->json();

        Sanctum::actingAs($this->userWith('compliance.view'));

        $this->getJson('/api/v1/policies')->assertOk()->assertJsonPath('data.0.title', 'Règlement intérieur des élèves');
        $this->postJson('/api/v1/policies', $this->policy(['title' => 'Autre politique']))->assertForbidden();
        $this->postJson('/api/v1/policies/'.$policy['id'].'/versions', ['summary' => 'Tentative'])->assertForbidden();
    }

    public function test_approving_a_version_keeps_the_previous_one(): void
    {
        $manager = $this->userWith('compliance.view', 'compliance.manage');
        Sanctum::actingAs($manager);

        $policy = $this->postJson('/api/v1/policies', $this->policy())->assertCreated()->json();
        $this->assertSame(0, $policy['current_version']);

        $this->postJson('/api/v1/policies/'.$policy['id'].'/versions', [
            'summary' => 'Version initiale approuvée par le conseil.',
            'approved_on' => '2026-01-10',
            'review_due_on' => '2027-01-10',
        ])->assertCreated()->assertJsonPath('version.version', 1);

        $this->postJson('/api/v1/policies/'.$policy['id'].'/versions', [
            'summary' => 'Ajout des règles sur les téléphones portables.',
            'approved_on' => '2026-06-01',
        ])->assertCreated()->assertJsonPath('version.version', 2);

        $this->getJson('/api/v1/policies/'.$policy['id'])
            ->assertOk()
            ->assertJsonPath('current_version', 2)
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('approved_on', '2026-06-01')
            ->assertJsonPath('versions.0.version', 2)
            ->assertJsonPath('versions.1.version', 1)
            ->assertJsonPath('versions.1.approved_on', '2026-01-10')
            ->assertJsonPath('versions.1.approved_by', $manager->name);

        $this->assertDatabaseCount('policy_versions', 2);
        $this->assertDatabaseHas('policy_versions', ['policy_id' => $policy['id'], 'version' => 1]);
        $this->assertDatabaseHas('activity_log', ['description' => 'policy.version_approved']);
    }

    public function test_the_calendar_flags_overdue_and_upcoming_items(): void
    {
        Sanctum::actingAs($this->userWith('compliance.view', 'compliance.manage'));

        $this->postJson('/api/v1/reference/compliance-items', $this->complianceItem([
            'title' => 'Inspection sanitaire', 'due_on' => today()->subDays(5)->toDateString(),
        ]))->assertCreated();

        $this->postJson('/api/v1/reference/compliance-items', $this->complianceItem([
            'title' => 'Agrément', 'due_on' => today()->addDays(15)->toDateString(),
        ]))->assertCreated();

        $this->postJson('/api/v1/reference/compliance-items', $this->complianceItem([
            'title' => 'Assemblée générale', 'due_on' => today()->addDays(90)->toDateString(),
        ]))->assertCreated();

        // A done item that was late is not overdue any more.
        $this->postJson('/api/v1/reference/compliance-items', $this->complianceItem([
            'title' => 'Déclaration fiscale', 'due_on' => today()->subDays(30)->toDateString(),
            'status' => 'done', 'completed_on' => today()->subDays(28)->toDateString(),
        ]))->assertCreated();

        $calendar = $this->getJson('/api/v1/compliance/calendar')->assertOk()->json();

        $this->assertSame(1, $calendar['overdue']);
        $this->assertSame(1, $calendar['due_soon']);
        $this->assertCount(4, $calendar['items']);
        $this->assertSame('Déclaration fiscale', $calendar['items'][0]['title']);
        $this->assertTrue($calendar['items'][1]['overdue']);
        $this->assertTrue($calendar['items'][2]['due_soon']);
        $this->assertFalse($calendar['items'][0]['overdue']);
    }

    public function test_insurance_and_consents_use_the_compliance_permissions(): void
    {
        $insurance = [
            'type' => 'accident', 'provider' => 'Ny Havana', 'cover_amount' => 200000000,
            'expires_on' => today()->subDays(12)->toDateString(), 'notes' => null, 'is_active' => true,
        ];

        Sanctum::actingAs($this->userWith('compliance.view'));
        $this->postJson('/api/v1/reference/insurance-policies', $insurance)->assertForbidden();

        Sanctum::actingAs($this->userWith('compliance.view', 'compliance.manage'));

        $this->postJson('/api/v1/reference/insurance-policies', $insurance)->assertCreated();
        $this->getJson('/api/v1/compliance/calendar')->assertOk()->assertJsonPath('insurance_expiring', 1);

        $student = Student::create([
            'student_number' => 'STU-1', 'first_name' => 'Lova', 'last_name' => 'Test', 'date_of_birth' => '2012-03-04',
        ]);
        $guardian = Guardian::create(['first_name' => 'Hery', 'last_name' => 'Test']);

        $consent = [
            'student_id' => $student->id,
            'purpose' => 'photo',
            'granted_by_guardian_id' => $guardian->id,
            'granted_at' => today()->subDays(30)->toDateString(),
            'withdrawn_at' => null,
        ];

        $this->postJson('/api/v1/reference/consents', $consent)->assertCreated();

        // One live consent per child and purpose.
        $this->postJson('/api/v1/reference/consents', $consent)
            ->assertStatus(422)
            ->assertJsonValidationErrors('purpose');

        // Withdrawal cannot predate the grant.
        $this->postJson('/api/v1/reference/consents', [...$consent, 'purpose' => 'trip', 'withdrawn_at' => today()->subDays(60)->toDateString()])
            ->assertStatus(422)
            ->assertJsonValidationErrors('withdrawn_at');
    }

    public function test_the_consent_register_lists_children_with_their_purpose(): void
    {
        Sanctum::actingAs($this->userWith('compliance.view', 'compliance.manage'));

        $student = Student::create([
            'student_number' => 'STU-2', 'first_name' => 'Lova', 'last_name' => 'Rakoto', 'date_of_birth' => '2012-03-04',
        ]);
        $guardian = Guardian::create(['first_name' => 'Hery', 'last_name' => 'Rakoto']);

        foreach (['photo', 'trip'] as $purpose) {
            $this->postJson('/api/v1/reference/consents', [
                'student_id' => $student->id,
                'purpose' => $purpose,
                'granted_by_guardian_id' => $guardian->id,
                'granted_at' => today()->subDays(10)->toDateString(),
                'withdrawn_at' => $purpose === 'trip' ? today()->subDays(2)->toDateString() : null,
            ])->assertCreated();
        }

        $register = $this->getJson('/api/v1/compliance/consents')->assertOk()->json();

        $this->assertSame(2, $register['granted'] + $register['withdrawn']);
        $this->assertSame(1, $register['granted']);
        $this->assertSame(1, $register['withdrawn']);
        $this->assertSame('Lova Rakoto', $register['items'][0]['student_name']);
        $this->assertSame('Hery Rakoto', $register['items'][0]['guardian_name']);
        $this->assertSame('STU-2', $register['items'][0]['student_number']);

        // Filtered by purpose.
        $trips = $this->getJson('/api/v1/compliance/consents?purpose=trip')->assertOk()->json();
        $this->assertCount(1, $trips['items']);
        $this->assertTrue($trips['items'][0]['withdrawn']);
    }

    public function test_the_dashboard_shows_compliance_counts_only_with_the_permission(): void
    {
        Sanctum::actingAs($this->userWith('compliance.view', 'compliance.manage'));
        $this->postJson('/api/v1/reference/compliance-items', $this->complianceItem([
            'due_on' => today()->subDays(3)->toDateString(),
        ]))->assertCreated();

        Sanctum::actingAs($this->userWith('dashboard.view', 'compliance.view'));

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('compliance.overdue', 1)
            ->assertJsonPath('compliance.due_soon', 0);

        // A teacher keeps the dashboard but gets no compliance block at all.
        Sanctum::actingAs($this->userWith('dashboard.view'));

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('compliance', null);
    }
}
