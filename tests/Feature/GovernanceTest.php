<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class GovernanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['governance.view', 'governance.manage'] as $permission) {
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

    private function body(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Conseil d’administration',
            'type' => 'board',
            'term_length_years' => 3,
            'bylaws' => 'Approuve le budget et le projet éducatif.',
            'is_active' => true,
        ], $overrides);
    }

    private function member(int $bodyId, array $overrides = []): array
    {
        return array_merge([
            'body_id' => $bodyId,
            'staff_id' => null,
            'full_name' => 'Mme Raharisoa Lalao',
            'role' => 'chair',
            'term_start' => '2026-01-01',
            'term_end' => '2029-12-31',
            'is_voting' => true,
        ], $overrides);
    }

    public function test_guests_cannot_read_governance(): void
    {
        $this->getJson('/api/v1/reference/governing-bodies')->assertUnauthorized();
        $this->getJson('/api/v1/reference/decision-rights')->assertUnauthorized();
    }

    public function test_a_viewer_reads_but_cannot_change_governance(): void
    {
        Sanctum::actingAs($this->userWith('governance.view'));

        $this->getJson('/api/v1/reference/governing-bodies')->assertOk();
        $this->postJson('/api/v1/reference/governing-bodies', $this->body())->assertForbidden();
    }

    public function test_a_manager_creates_a_body_with_its_members_and_the_change_is_audited(): void
    {
        Sanctum::actingAs($this->userWith('governance.view', 'governance.manage'));

        $body = $this->postJson('/api/v1/reference/governing-bodies', $this->body())->assertCreated()->json();

        $this->postJson('/api/v1/reference/governing-members', $this->member($body['id']))
            ->assertCreated()
            ->assertJsonPath('full_name', 'Mme Raharisoa Lalao');

        $this->assertDatabaseHas('governing_members', ['body_id' => $body['id'], 'role' => 'chair']);
        $this->assertDatabaseHas('activity_log', ['description' => 'governing-bodies.created']);
        $this->assertDatabaseHas('activity_log', ['description' => 'governing-members.created']);
    }

    public function test_members_are_filtered_by_body_and_terms_are_validated(): void
    {
        Sanctum::actingAs($this->userWith('governance.view', 'governance.manage'));

        $first = $this->postJson('/api/v1/reference/governing-bodies', $this->body())->json();
        $second = $this->postJson('/api/v1/reference/governing-bodies', $this->body([
            'name' => 'Conseil consultatif', 'type' => 'advisory', 'term_length_years' => 2,
        ]))->json();

        foreach ([$first, $second] as $body) {
            $this->postJson('/api/v1/reference/governing-members', $this->member($body['id'], [
                'full_name' => 'Membre '.$body['id'],
            ]))->assertCreated();
        }

        $this->getJson('/api/v1/reference/governing-members?body_id='.$first['id'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body_id', $first['id']);

        // A term cannot end before it starts.
        $this->postJson('/api/v1/reference/governing-members', $this->member($first['id'], [
            'term_end' => '2025-01-01',
        ]))->assertStatus(422)->assertJsonValidationErrors('term_end');
    }

    public function test_committee_meetings_keep_their_minutes(): void
    {
        Sanctum::actingAs($this->userWith('governance.view', 'governance.manage'));

        $committee = $this->postJson('/api/v1/reference/committees', [
            'name' => 'Commission pédagogique',
            'purpose' => 'Suivre les résultats.',
            'owner_staff_id' => null,
            'is_active' => true,
        ])->assertCreated()->json();

        $this->postJson('/api/v1/reference/committee-meetings', [
            'committee_id' => $committee['id'],
            'held_at' => '2026-11-06',
            'agenda' => 'Résultats du premier trimestre.',
            'minutes' => 'Le taux de réussite progresse de 4 points.',
        ])->assertCreated();

        $this->getJson('/api/v1/reference/committee-meetings?committee_id='.$committee['id'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.minutes', 'Le taux de réussite progresse de 4 points.');

        // A meeting needs a date; minutes are optional.
        $this->postJson('/api/v1/reference/committee-meetings', [
            'committee_id' => $committee['id'],
            'agenda' => 'Sans date',
            'minutes' => null,
        ])->assertStatus(422)->assertJsonValidationErrors('held_at');
    }

    public function test_decision_rights_are_recorded(): void
    {
        Sanctum::actingAs($this->userWith('governance.view', 'governance.manage'));

        $this->postJson('/api/v1/reference/decision-rights', [
            'area' => 'finance',
            'decision' => 'Approuver le budget annuel',
            'deciding_role' => 'director',
            'notes' => 'Après avis du conseil.',
        ])->assertCreated();

        $this->getJson('/api/v1/reference/decision-rights')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.deciding_role', 'director');

        // An unknown area is rejected.
        $this->postJson('/api/v1/reference/decision-rights', [
            'area' => 'transport',
            'decision' => 'Choisir le prestataire',
            'deciding_role' => 'director',
        ])->assertStatus(422)->assertJsonValidationErrors('area');
    }

    private function staff(string $number): Staff
    {
        return Staff::create([
            'employee_number' => $number,
            'first_name' => 'Marie',
            'last_name' => 'Test',
            'position' => 'Enseignante',
        ]);
    }

    public function test_duplicate_bodies_committee_members_and_decision_rights_are_validation_errors(): void
    {
        Sanctum::actingAs($this->userWith('governance.view', 'governance.manage'));

        $body = $this->postJson('/api/v1/reference/governing-bodies', $this->body())->assertCreated()->json();

        $this->postJson('/api/v1/reference/governing-bodies', $this->body())
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');

        // The row itself can still be updated with its own name.
        $this->putJson('/api/v1/reference/governing-bodies/'.$body['id'], $this->body(['term_length_years' => 4]))
            ->assertOk()
            ->assertJsonPath('term_length_years', 4);

        $committee = $this->postJson('/api/v1/reference/committees', [
            'name' => 'Commission pédagogique', 'purpose' => null, 'owner_staff_id' => null, 'is_active' => true,
        ])->assertCreated()->json();

        $this->postJson('/api/v1/reference/committees', [
            'name' => 'Commission pédagogique', 'purpose' => null, 'owner_staff_id' => null, 'is_active' => true,
        ])->assertStatus(422)->assertJsonValidationErrors('name');

        $staff = $this->staff('EMP-T-1');

        $this->postJson('/api/v1/reference/committee-members', [
            'committee_id' => $committee['id'], 'staff_id' => $staff->id, 'role' => 'member',
        ])->assertCreated();

        $this->postJson('/api/v1/reference/committee-members', [
            'committee_id' => $committee['id'], 'staff_id' => $staff->id, 'role' => 'chair',
        ])->assertStatus(422)->assertJsonValidationErrors('staff_id');

        $this->postJson('/api/v1/reference/decision-rights', [
            'area' => 'finance', 'decision' => 'Approuver le budget annuel', 'deciding_role' => 'director',
        ])->assertCreated();

        $this->postJson('/api/v1/reference/decision-rights', [
            'area' => 'finance', 'decision' => 'Approuver le budget annuel', 'deciding_role' => 'board',
        ])->assertStatus(422)->assertJsonValidationErrors('decision');

        // The same decision in another area is a different right.
        $this->postJson('/api/v1/reference/decision-rights', [
            'area' => 'academics', 'decision' => 'Approuver le budget annuel', 'deciding_role' => 'director',
        ])->assertCreated();
    }

    public function test_a_member_needs_a_staff_link_or_an_external_name(): void
    {
        Sanctum::actingAs($this->userWith('governance.view', 'governance.manage'));

        $body = $this->postJson('/api/v1/reference/governing-bodies', $this->body())->assertCreated()->json();

        $this->postJson('/api/v1/reference/governing-members', $this->member($body['id'], ['full_name' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('full_name');

        $staff = $this->staff('EMP-T-2');

        $this->postJson('/api/v1/reference/governing-members', $this->member($body['id'], [
            'staff_id' => $staff->id,
            'full_name' => null,
        ]))->assertCreated();

        $this->postJson('/api/v1/reference/governing-members', $this->member($body['id']))->assertCreated();
    }
}
