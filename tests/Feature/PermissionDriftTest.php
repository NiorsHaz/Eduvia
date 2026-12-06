<?php

namespace Tests\Feature;

use App\Services\PermissionSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PermissionDriftTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_catalogue_and_matrix_are_self_consistent(): void
    {
        $this->assertSame([], PermissionSync::validate());
    }

    public function test_no_permission_is_declared_twice(): void
    {
        $catalogue = PermissionSync::permissions();

        $this->assertSame($catalogue, array_values(array_unique($catalogue)));
    }

    public function test_route_middleware_only_names_declared_permissions(): void
    {
        $declared = PermissionSync::permissions();
        $used = [];

        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! str_starts_with($middleware, 'permission:')) {
                    continue;
                }

                foreach (preg_split('/[|,]/', substr($middleware, strlen('permission:'))) as $name) {
                    $name = trim($name);

                    if ($name !== '') {
                        $used[$name] = true;
                    }
                }
            }
        }

        $this->assertNotSame([], $used, 'No permission middleware was found: the scan itself is broken.');
        $this->assertSame([], array_values(array_diff(array_keys($used), $declared)));
    }

    public function test_reference_resources_only_name_declared_permissions(): void
    {
        $declared = PermissionSync::permissions();
        $used = [];

        foreach (config('references') as $definition) {
            foreach (['read', 'write'] as $key) {
                if (! empty($definition[$key])) {
                    $used[$definition[$key]] = true;
                }
            }
        }

        $this->assertNotSame([], $used);
        $this->assertSame([], array_values(array_diff(array_keys($used), $declared)));
    }

    public function test_the_frontend_only_names_declared_permissions(): void
    {
        $declared = PermissionSync::permissions();
        $used = [];

        foreach ([resource_path('js/router.js'), resource_path('js/layout/AppLayout.vue')] as $path) {
            $this->assertFileExists($path);

            preg_match_all("/permission:\\s*'([^']+)'/", file_get_contents($path), $matches);

            foreach ($matches[1] as $name) {
                $used[trim($name)] = true;
            }
        }

        $this->assertNotSame([], $used);
        $this->assertSame([], array_values(array_diff(array_keys($used), $declared)));
    }

    public function test_the_migration_created_every_permission_on_the_configured_guard(): void
    {
        $this->assertSame(
            count(PermissionSync::permissions()),
            Permission::query()->where('guard_name', config('permissions.guard'))->count(),
        );
    }

    public function test_sync_honours_a_guard_changed_in_configuration(): void
    {
        config(['permissions.guard' => 'api']);

        PermissionSync::sync();

        $this->assertSame(
            count(PermissionSync::permissions()),
            Permission::query()->where('guard_name', 'api')->count(),
        );
    }

    public function test_a_second_sync_is_a_no_op_and_writes_no_audit_entry(): void
    {
        $before = $this->auditCount();

        PermissionSync::sync();

        $this->assertSame($before, $this->auditCount());
    }

    public function test_a_real_change_is_written_to_the_audit_log(): void
    {
        Permission::query()
            ->where('name', 'equity.manage')
            ->where('guard_name', config('permissions.guard'))
            ->delete();

        PermissionSync::sync();

        $activity = DB::table('activity_log')->where('description', 'permissions.synced')->latest('id')->first();

        $this->assertNotNull($activity);
        $this->assertSame('permissions', $activity->log_name);

        $properties = json_decode($activity->properties, true);

        $this->assertSame(53, $properties['before']['permissions']);
        $this->assertSame(54, $properties['after']['permissions']);
        $this->assertSame(config('permissions.guard'), $properties['guard']);
    }

    private function auditCount(): int
    {
        return DB::table('activity_log')->where('description', 'permissions.synced')->count();
    }
}
