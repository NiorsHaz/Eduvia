<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\SchoolModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolModuleBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_creates_missing_rows_for_every_school(): void
    {
        $expectedModules = count(config('modules.modules', []));
        $schools = School::count();

        $this->artisan('school:modules:backfill')->assertExitCode(0);

        $this->assertSame($schools * $expectedModules, SchoolModule::count());
    }

    public function test_backfill_is_idempotent(): void
    {
        $this->artisan('school:modules:backfill')->assertExitCode(0);
        $before = SchoolModule::count();

        $this->artisan('school:modules:backfill')->assertExitCode(0);

        $this->assertSame($before, SchoolModule::count());
    }
}
