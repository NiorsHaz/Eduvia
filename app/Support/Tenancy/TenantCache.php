<?php

namespace App\Support\Tenancy;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Cache access that is namespaced per tenant.
 *
 * Raw Cache:: calls are global: a key written for school A is readable by
 * school B if both happen to use the same key, and a value computed for one
 * tenant can be served to another. Every tenant-scoped cache read or write
 * must go through here so the active school id becomes part of the key.
 *
 * Fails closed: with no resolved tenant there is no safe namespace, so the
 * call throws TenantNotResolved rather than silently falling back to a shared
 * bucket.
 */
final class TenantCache
{
    public function __construct(
        private readonly Repository $cache,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * The fully-qualified cache key for the active tenant.
     */
    public function key(string $key): string
    {
        $id = $this->tenant->id();

        if ($id === null) {
            throw new TenantNotResolved('No tenant context is resolved for a tenant-scoped cache operation.');
        }

        return 'school:'.$id.':'.$key;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->cache->get($this->key($key), $default);
    }

    public function has(string $key): bool
    {
        return $this->cache->has($this->key($key));
    }

    public function put(string $key, mixed $value, mixed $ttl = null): bool
    {
        return $this->cache->put($this->key($key), $value, $ttl);
    }

    public function remember(string $key, mixed $ttl, \Closure $callback): mixed
    {
        return $this->cache->remember($this->key($key), $ttl, $callback);
    }

    public function rememberForever(string $key, \Closure $callback): mixed
    {
        return $this->cache->rememberForever($this->key($key), $callback);
    }

    public function forget(string $key): bool
    {
        return $this->cache->forget($this->key($key));
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        return $this->cache->pull($this->key($key), $default);
    }

    /**
     * A key that is intentionally shared across all tenants (e.g. platform
     * reference data). Use sparingly and only when the value contains no
     * tenant data.
     */
    public function globalKey(string $key): string
    {
        return 'global:'.$key;
    }
}
