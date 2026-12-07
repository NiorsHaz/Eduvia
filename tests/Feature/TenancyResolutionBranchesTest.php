<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The two resolution branches that the main tenancy suite does not reach:
 * host-based resolution, and what a numeric school id means to a normal user.
 *
 * The requests use absolute URLs on purpose: the test client rebuilds the Host
 * header from a relative URL's base (localhost), which would bypass the host
 * branch entirely.
 */
class TenancyResolutionBranchesTest extends TestCase
{
    use RefreshDatabase;

    private function school(string $slug = 'ecole-b'): School
    {
        return School::create([
            'name' => 'École B',
            'slug' => $slug,
            'status' => 'active',
        ]);
    }

    private function attach(User $user, School $school): void
    {
        SchoolMembership::create([
            'school_id' => $school->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
    }

    private function memberOf(School $school): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $this->attach($user, $school);

        return $user;
    }

    public function test_a_subdomain_wins_over_the_default_school(): void
    {
        config(['tenancy.domain' => 'ecole.test']);

        $default = School::first();
        $school = $this->school();

        // A member of both, with the other one as default: only the host can
        // select école-b, so a passing assertion proves the branch ran.
        $user = $this->memberOf($school);
        $this->attach($user, $default);
        $user->forceFill(['default_school_id' => $default->id])->save();

        Sanctum::actingAs($user);

        $this->getJson('http://ecole-b.ecole.test/api/v1/auth/me')->assertOk();

        $this->assertSame($school->id, app(TenantContext::class)->id());
    }

    public function test_a_subdomain_the_account_cannot_open_is_a_404(): void
    {
        config(['tenancy.domain' => 'ecole.test']);

        $this->school();
        Sanctum::actingAs($this->memberOf(School::first()));

        $this->getJson('http://ecole-b.ecole.test/api/v1/auth/me')
            ->assertStatus(404)
            ->assertJsonPath('code', 'school_not_found');
    }

    public function test_a_subdomain_is_ignored_without_a_configured_base_domain(): void
    {
        config(['tenancy.domain' => null]);

        $this->school();
        Sanctum::actingAs(User::factory()->create(['status' => 'active']));

        // Two schools and no selector: the host is not a tenant source, so the
        // request fails closed rather than guessing from the label.
        $this->getJson('http://ecole-b.localhost/api/v1/auth/me')
            ->assertStatus(409)
            ->assertJsonPath('code', 'school_required');
    }

    public function test_a_numeric_school_id_is_refused_for_a_non_admin(): void
    {
        $own = School::first();
        Sanctum::actingAs($this->memberOf($own));

        // Even the account's own school: non-admins address schools by slug.
        $this->withHeader('X-School', (string) $own->id)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(404)
            ->assertJsonPath('code', 'school_not_found');

        // The slug still works for the same school.
        $this->withHeader('X-School', $own->slug)
            ->getJson('/api/v1/auth/me')
            ->assertOk();
    }
}
