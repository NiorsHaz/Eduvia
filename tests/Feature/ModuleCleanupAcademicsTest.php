<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Level;
use App\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleCleanupAcademicsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cleanup_soft_deletes_academics_records_when_disabled(): void
    {
        $school = School::first();
        $all = array_keys((array) config('modules.modules', []));
        $school->update(['enabled_modules' => array_values(array_diff($all, ['academics']))]);

        app(TenantContext::class)->set($school);
        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-06-30']);
        $level = Level::create(['name' => 'Level 1', 'code' => 'L1']);
        $classroom = Classroom::create(['name' => 'Test Class', 'academic_year_id' => $year->id, 'level_id' => $level->id]);

        $this->artisan('modules:cleanup')->assertExitCode(0);

        $this->assertSoftDeleted('classes', ['id' => $classroom->id]);
    }
}
