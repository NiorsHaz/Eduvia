<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create([
            'email' => 'owner@school.mg',
            'password' => bcrypt('secret'),
            'status' => 'active',
            'is_platform_admin' => true,
        ]);
    }

    private function token(): string
    {
        $res = $this->postJson('/api/v1/platform/login', [
            'email' => 'owner@school.mg',
            'password' => 'secret',
        ]);

        return $res->json('token');
    }

    public function test_login_rejects_bad_credentials(): void
    {
        $this->postJson('/api/v1/platform/login', [
            'email' => 'owner@school.mg',
            'password' => 'wrong',
        ])->assertStatus(401);
    }

    public function test_requires_auth(): void
    {
        $this->getJson('/api/v1/platform/schools')->assertStatus(401);
    }

    public function test_lists_schools_with_valid_token(): void
    {
        $token = $this->token();

        $this->getJson('/api/v1/platform/schools', ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertJsonStructure([['id', 'name', 'slug', 'status', 'modules']]);
    }

    public function test_can_toggle_module(): void
    {
        $token = $this->token();
        $school = School::first();

        $this->putJson("/api/v1/platform/schools/{$school->id}/modules/finance", ['enabled' => false], ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertJsonPath('enabled', false);

        $this->assertNotContains('finance', $school->fresh()->enabled_modules ?? []);
    }

    public function test_can_update_school_status(): void
    {
        $token = $this->token();
        $school = School::first();

        $this->putJson("/api/v1/platform/schools/{$school->id}", ['status' => 'suspended'], ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertJsonPath('status', 'suspended');
    }
}
