<?php

namespace Tests;

use App\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tenant-scoped queries now fail closed without a context. Resolve the
        // adopted school (single-school installs) so the suite keeps running,
        // while tests that need a specific school can override this.
        if (Schema::hasTable('schools')) {
            $school = School::query()->first();

            $context = app(TenantContext::class);

            if ($school) {
                $context->set($school);
            } else {
                $context->clear();
            }
        }
    }
}
