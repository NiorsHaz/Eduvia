<?php

namespace Database\Seeders\Concerns;

use App\Models\School;
use App\Support\Tenancy\TenantContext;

/**
 * Demo seeders run outside an HTTP request, so nothing resolves the tenant for
 * them. This sets the context to the adopted school and returns its id.
 */
trait ResolvesTenantSchool
{
    protected function tenantSchoolId(): ?int
    {
        $school = School::query()->first();

        if ($school) {
            app(TenantContext::class)->set($school);
        }

        return $school?->id;
    }
}
