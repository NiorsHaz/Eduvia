<?php

namespace Tests\Feature;

use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SchoolProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['settings.view', 'settings.manage'] as $permission) {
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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'legal_name' => 'Lycée Horizon',
            'short_name' => 'Horizon',
            'school_type' => 'private',
            'education_levels' => 'Collège, Lycée',
            'languages' => 'fr, en, mg',
            'currency' => 'MGA',
            'timezone' => 'Indian/Antananarivo',
            'founded_on' => '1998-09-01',
            'legal_identifier' => 'NIF 400-123-456',
            'address' => 'Antananarivo',
            'phone' => '+261 34 00 000 00',
            'email' => 'contact@lycee-horizon.mg',
            'website' => null,
            'logo_path' => null,
            'mission' => 'Former des élèves autonomes.',
        ], $overrides);
    }

    public function test_guests_cannot_read_the_profile(): void
    {
        $this->getJson('/api/v1/school-profile')->assertUnauthorized();
    }

    public function test_the_public_identity_needs_no_session(): void
    {
        SchoolProfile::create($this->payload(['short_name' => 'Horizon']));

        $this->getJson('/api/v1/school-profile/public')
            ->assertOk()
            ->assertJson(['name' => 'Horizon', 'logo_path' => null]);
    }

    public function test_reading_creates_the_single_profile_when_missing(): void
    {
        Sanctum::actingAs($this->userWith('settings.view'));

        $this->getJson('/api/v1/school-profile')
            ->assertOk()
            ->assertJsonPath('legal_name', config('school.name'))
            ->assertJsonMissingPath('singleton');

        $this->assertSame(1, SchoolProfile::count());
    }

    public function test_only_one_profile_row_can_exist(): void
    {
        SchoolProfile::create($this->payload());

        $this->expectException(QueryException::class);

        SchoolProfile::create($this->payload(['legal_name' => 'Second school']));
    }

    public function test_a_viewer_cannot_update_the_profile(): void
    {
        Sanctum::actingAs($this->userWith('settings.view'));

        $this->putJson('/api/v1/school-profile', $this->payload())->assertForbidden();
    }

    public function test_a_manager_updates_the_profile_and_the_change_is_audited(): void
    {
        $user = $this->userWith('settings.manage');
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/school-profile', $this->payload([
            'legal_name' => 'Lycée Eduvia',
            'short_name' => 'Eduvia',
        ]))
            ->assertOk()
            ->assertJsonPath('legal_name', 'Lycée Eduvia')
            ->assertJsonPath('display_name', 'Eduvia');

        $this->assertDatabaseHas('school_profiles', [
            'legal_name' => 'Lycée Eduvia',
            'updated_by' => $user->id,
        ]);
        $this->assertDatabaseHas('activity_log', ['description' => 'school_profile.updated']);
    }

    public function test_updating_validates_required_fields(): void
    {
        Sanctum::actingAs($this->userWith('settings.manage'));

        $this->putJson('/api/v1/school-profile', ['legal_name' => '', 'school_type' => 'unknown'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['legal_name', 'school_type', 'currency', 'timezone']);
    }
}
