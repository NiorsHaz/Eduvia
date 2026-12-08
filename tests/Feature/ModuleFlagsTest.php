<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\SchoolModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ModuleFlagsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['settings.view', 'settings.manage', 'finance.view'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_modules_list_defaults_to_enabled(): void
    {
        Sanctum::actingAs($this->userWith('settings.view'));

        $this->getJson('/api/v1/settings/modules')
            ->assertOk()
            ->assertJsonFragment(['module' => 'finance', 'enabled' => true]);
    }

    public function test_toggle_module_persists(): void
    {
        Sanctum::actingAs($this->userWith('settings.view', 'settings.manage'));

        $this->putJson('/api/v1/settings/modules/finance', ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('enabled', false);

        $this->assertDatabaseHas('school_modules', [
            'module' => 'finance',
            'enabled' => 0,
        ]);
    }

    public function test_disabled_module_blocks_its_routes(): void
    {
        SchoolModule::create([
            'school_id' => School::first()->id,
            'module' => 'finance',
            'enabled' => false,
            'enabled_at' => null,
        ]);

        Sanctum::actingAs($this->userWith('finance.view'));

        $this->getJson('/api/v1/finance/summary')
            ->assertStatus(403)
            ->assertJsonPath('code', 'module_disabled');
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create(['status' => 'active']);

        foreach ($permissions as $permission) {
            $user->givePermissionTo($permission);
        }

        return $user;
    }
}
