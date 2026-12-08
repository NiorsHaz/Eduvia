<?php

namespace Tests\Feature;

use App\Models\School;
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

        $school = School::first();
        $this->assertNotContains('finance', $school->fresh()->enabled_modules ?? []);
    }

    public function test_disabled_module_hides_settings_groups(): void
    {
        $all = array_keys((array) config('modules.modules', []));
        $school = School::first();
        $school->update(['enabled_modules' => array_values(array_diff($all, ['academics']))]);

        Sanctum::actingAs($this->userWith('settings.view'));

        $response = $this->getJson('/api/v1/settings')->assertOk();
        $modules = array_keys($response->json('modules'));
        $this->assertNotContains('grading', $modules);
    }

    public function test_disabled_module_blocks_its_routes(): void
    {
        $all = array_keys((array) config('modules.modules', []));
        $school = School::first();
        $school->update(['enabled_modules' => array_values(array_diff($all, ['finance']))]);

        Sanctum::actingAs($this->userWith('finance.view'));

        $this->getJson('/api/v1/finance/summary')
            ->assertStatus(403)
            ->assertJsonPath('code', 'module_disabled');
    }

    public function test_null_enabled_modules_means_all_enabled(): void
    {
        $school = School::first();
        $school->update(['enabled_modules' => null]);

        foreach (array_keys((array) config('modules.modules', [])) as $module) {
            $this->assertTrue($school->fresh()->hasModule($module));
        }
    }

    public function test_empty_enabled_modules_means_none_enabled(): void
    {
        $school = School::first();
        $school->update(['enabled_modules' => []]);

        foreach (array_keys((array) config('modules.modules', [])) as $module) {
            $this->assertFalse($school->fresh()->hasModule($module));
        }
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
