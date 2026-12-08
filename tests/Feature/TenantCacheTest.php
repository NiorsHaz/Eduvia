<?php

namespace Tests\Feature;

use App\Models\School;
use App\Support\Tenancy\TenantCache;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantNotResolved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantCacheTest extends TestCase
{
    use RefreshDatabase;

    private function secondSchool(): School
    {
        return School::create(['name' => 'École B', 'slug' => 'ecole-b', 'status' => 'active']);
    }

    public function test_key_is_namespaced_by_active_school(): void
    {
        $school = School::first();

        app(TenantContext::class)->set($school);

        $this->assertSame('school:'.$school->id.':foo', app(TenantCache::class)->key('foo'));
    }

    public function test_different_tenants_get_different_keys(): void
    {
        $a = School::first();
        $b = $this->secondSchool();

        app(TenantContext::class)->set($a);
        $keyA = app(TenantCache::class)->key('foo');

        app(TenantContext::class)->set($b);
        $keyB = app(TenantCache::class)->key('foo');

        $this->assertNotSame($keyA, $keyB);
    }

    public function test_operations_fail_closed_without_tenant_context(): void
    {
        app(TenantContext::class)->clear();

        $this->expectException(TenantNotResolved::class);
        app(TenantCache::class)->key('foo');
    }

    public function test_round_trip_uses_tenant_namespace(): void
    {
        $school = School::first();
        app(TenantContext::class)->set($school);

        $cache = app(TenantCache::class);
        $cache->put('bar', 'value', 60);

        $this->assertTrue($cache->has('bar'));
        $this->assertSame('value', $cache->get('bar'));
        $this->assertSame('value', $cache->remember('bar', 60, fn () => 'computed'));
        $this->assertTrue($cache->forget('bar'));
        $this->assertFalse($cache->has('bar'));
    }

    public function test_remember_computes_and_stores(): void
    {
        $school = School::first();
        app(TenantContext::class)->set($school);

        $cache = app(TenantCache::class);
        $calls = 0;
        $first = $cache->remember('baz', 60, function () use (&$calls) {
            $calls++;

            return 'computed-'.$calls;
        });
        $second = $cache->remember('baz', 60, function () use (&$calls) {
            $calls++;

            return 'computed-'.$calls;
        });

        $this->assertSame('computed-1', $first);
        $this->assertSame('computed-1', $second);
        $this->assertSame(1, $calls);
    }
}
