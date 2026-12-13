<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ModuleUsageTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('settings.view', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_usage_row_created_for_module_gated_request(): void
    {
        $school = School::first();
        $user = User::factory()->create(['status' => 'active']);
        $user->givePermissionTo('settings.view');

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/settings/modules')
            ->assertOk();

        $this->assertDatabaseHas('module_usage', [
            'school_id' => $school->id,
            'module' => 'settings',
            'metric' => 'api_calls',
        ]);
    }
}
