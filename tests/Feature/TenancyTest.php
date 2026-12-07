<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveSchool;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenancyTest extends TestCase
{
    use RefreshDatabase;

    private function secondSchool(array $overrides = []): School
    {
        return School::create(array_merge([
            'name' => 'École B',
            'slug' => 'ecole-b',
            'status' => 'active',
        ], $overrides));
    }

    private function memberOf(School $school, array $overrides = []): User
    {
        $user = User::factory()->create(['status' => 'active']);

        SchoolMembership::create(array_merge([
            'school_id' => $school->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ], $overrides));

        return $user;
    }

    public function test_the_migration_adopts_the_existing_school(): void
    {
        $this->assertSame(1, School::count());

        $school = School::first();
        $this->assertSame(config('school.name'), $school->name);
        $this->assertSame('active', $school->status);
        $this->assertSame(config('school.currency'), $school->currency);
    }

    public function test_a_single_school_install_keeps_working_without_a_header(): void
    {
        Sanctum::actingAs(User::factory()->create(['status' => 'active']));

        $this->getJson('/api/v1/auth/me')->assertOk();

        $this->assertSame(School::first()->id, app(TenantContext::class)->id());
    }

    public function test_the_header_selects_a_school_the_account_belongs_to(): void
    {
        $school = $this->secondSchool();
        Sanctum::actingAs($this->memberOf($school));

        $this->withHeader('X-School', 'ecole-b')
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        $this->assertSame($school->id, app(TenantContext::class)->id());
    }

    public function test_a_member_cannot_name_a_school_they_do_not_belong_to(): void
    {
        $own = School::first();
        $other = $this->secondSchool();

        Sanctum::actingAs($this->memberOf($own));

        $this->withHeader('X-School', $other->slug)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(404)
            ->assertJsonPath('code', 'school_not_found');
    }

    public function test_an_unknown_school_slug_is_a_404(): void
    {
        Sanctum::actingAs($this->memberOf(School::first()));

        $this->withHeader('X-School', 'does-not-exist')
            ->getJson('/api/v1/auth/me')
            ->assertStatus(404)
            ->assertJsonPath('code', 'school_not_found');
    }

    public function test_several_schools_and_no_selection_fails_closed(): void
    {
        $this->secondSchool();

        Sanctum::actingAs(User::factory()->create(['status' => 'active']));

        $this->getJson('/api/v1/auth/me')
            ->assertStatus(409)
            ->assertJsonPath('code', 'school_required');
    }

    public function test_an_ambiguous_membership_lists_the_schools_it_can_open(): void
    {
        $first = School::first();
        $second = $this->secondSchool();

        $user = $this->memberOf($first);
        SchoolMembership::create([
            'school_id' => $second->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertStatus(409)
            ->assertJsonPath('code', 'school_required')
            ->assertJsonCount(2, 'schools');
    }

    public function test_the_default_school_wins_when_the_account_has_several(): void
    {
        $first = School::first();
        $second = $this->secondSchool();

        $user = $this->memberOf($first);
        SchoolMembership::create([
            'school_id' => $second->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $user->forceFill(['default_school_id' => $second->id])->save();

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')->assertOk();

        $this->assertSame($second->id, app(TenantContext::class)->id());
    }

    public function test_only_an_active_membership_counts(): void
    {
        $own = School::first();
        $other = $this->secondSchool();

        $user = $this->memberOf($own);
        SchoolMembership::create([
            'school_id' => $other->id,
            'user_id' => $user->id,
            'status' => 'invited',
        ]);

        Sanctum::actingAs($user);

        // No header: the invited school is invisible, the active one resolves.
        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->assertSame($own->id, app(TenantContext::class)->id());

        // Named explicitly: still no access, and no hint that it exists.
        $this->withHeader('X-School', $other->slug)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(404);
    }

    public function test_a_suspended_school_resolves_and_says_so(): void
    {
        $school = $this->secondSchool(['slug' => 'suspendue', 'status' => 'suspended']);
        Sanctum::actingAs($this->memberOf($school));

        $this->withHeader('X-School', 'suspendue')
            ->getJson('/api/v1/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('code', 'school_suspended');

        // Its only membership, so no header also resolves to it, not to 409.
        $this->getJson('/api/v1/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('code', 'school_suspended');
    }

    public function test_a_closed_school_does_not_resolve(): void
    {
        $school = $this->secondSchool(['slug' => 'fermee', 'status' => 'closed']);
        Sanctum::actingAs($this->memberOf($school));

        $this->withHeader('X-School', 'fermee')
            ->getJson('/api/v1/auth/me')
            ->assertStatus(404)
            ->assertJsonPath('code', 'school_not_found');
    }

    public function test_a_read_only_school_serves_reads_but_refuses_writes(): void
    {
        $school = $this->secondSchool(['slug' => 'lecture-seule', 'status' => 'read_only']);
        Sanctum::actingAs($this->memberOf($school));

        $this->withHeader('X-School', 'lecture-seule')
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        $this->withHeader('X-School', 'lecture-seule')
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(403)
            ->assertJsonPath('code', 'school_read_only');
    }

    public function test_a_platform_admin_may_open_any_school(): void
    {
        $school = $this->secondSchool();

        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');

        Sanctum::actingAs($admin);

        $this->withHeader('X-School', (string) $school->id)
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        $this->assertSame($school->id, app(TenantContext::class)->id());
    }

    public function test_route_binding_runs_after_tenant_resolution(): void
    {
        $route = collect(Route::getRoutes())->first(
            fn ($route) => $route->uri() === 'api/v1/students/{student}'
                && in_array('GET', $route->methods(), true)
        );

        $this->assertNotNull($route);

        $middleware = $route->gatherMiddleware();

        $resolve = array_search(ResolveSchool::class, $middleware, true);
        $bind = array_search(SubstituteBindings::class, $middleware, true);

        $this->assertNotFalse($resolve, 'ResolveSchool is missing from the route.');
        $this->assertNotFalse($bind, 'SubstituteBindings is missing from the route.');
        $this->assertLessThan($bind, $resolve, 'Tenant resolution must precede route binding.');
    }

    public function test_signed_out_requests_are_not_resolved(): void
    {
        $this->getJson('/api/v1/school-profile')->assertUnauthorized();
        $this->getJson('/api/v1/school-profile/public')->assertOk();
    }
}
