<?php

namespace Tests\Feature;

use App\Models\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.platform_admin_token' => 'platform-secret']);
    }

    public function test_requires_token(): void
    {
        $this->getJson('/api/v1/platform/schools')->assertStatus(401);
    }

    public function test_rejects_wrong_token(): void
    {
        $this->getJson('/api/v1/platform/schools', ['X-Platform-Token' => 'wrong'])->assertStatus(401);
    }

    public function test_lists_schools_with_valid_token(): void
    {
        $this->getJson('/api/v1/platform/schools', ['X-Platform-Token' => 'platform-secret'])
            ->assertOk()
            ->assertJsonStructure([['id', 'name', 'slug', 'status', 'modules']]);
    }

    public function test_can_toggle_module(): void
    {
        $school = School::first();

        $this->putJson("/api/v1/platform/schools/{$school->id}/modules/finance", ['enabled' => false], ['X-Platform-Token' => 'platform-secret'])
            ->assertOk()
            ->assertJsonPath('enabled', false);

        $this->assertDatabaseHas('school_modules', [
            'school_id' => $school->id,
            'module' => 'finance',
            'enabled' => 0,
        ]);
    }

    public function test_can_update_school_status(): void
    {
        $school = School::first();

        $this->putJson("/api/v1/platform/schools/{$school->id}", ['status' => 'suspended'], ['X-Platform-Token' => 'platform-secret'])
            ->assertOk()
            ->assertJsonPath('status', 'suspended');
    }
}
