<?php

namespace Tests\Unit;

use App\Services\PermissionSync;
use Tests\TestCase;

class PermissionSyncTest extends TestCase
{
    public function test_the_matrix_passes_its_own_validation(): void
    {
        $this->assertSame([], PermissionSync::validate());
    }

    public function test_permission_names_follow_resource_action(): void
    {
        foreach (PermissionSync::permissions() as $permission) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $permission);
        }
    }

    public function test_the_super_admin_holds_the_whole_catalogue(): void
    {
        $this->assertEqualsCanonicalizing(
            PermissionSync::permissions(),
            PermissionSync::matrix()['super_admin'],
        );
    }

    public function test_the_guard_comes_from_configuration(): void
    {
        config(['permissions.guard' => 'api']);

        $this->assertSame('api', PermissionSync::guardName());
    }
}
