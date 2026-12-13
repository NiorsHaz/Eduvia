<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\Student;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_cleanup_soft_deletes_people_records_when_disabled(): void
    {
        $school = School::first();
        $all = array_keys((array) config('modules.modules', []));
        $school->update(['enabled_modules' => array_values(array_diff($all, ['people']))]);

        app(TenantContext::class)->set($school);
        $student = Student::create(['first_name' => 'Test', 'last_name' => 'User', 'status' => 'active', 'student_number' => 'STU-TEST-1', 'date_of_birth' => '2010-01-01']);

        $this->artisan('modules:cleanup')->assertExitCode(0);

        $this->assertSoftDeleted('students', ['id' => $student->id]);
    }
}
