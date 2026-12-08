<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\SchoolModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_provision_creates_school_campus_admin_and_modules(): void
    {
        $this->artisan('school:provision', [
            'name' => 'École Test',
            'slug' => 'test',
            'email' => 'admin@test.mg',
            '--password' => 'Password123!',
        ])->assertExitCode(0);

        $school = School::where('slug', 'test')->first();
        $this->assertNotNull($school);
        $this->assertSame('trial', $school->status);

        $this->assertDatabaseHas('campuses', [
            'school_id' => $school->id,
            'name' => 'École Test — Campus principal',
        ]);

        $user = User::where('email', 'admin@test.mg')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('director'));

        $this->assertDatabaseHas('school_user', [
            'school_id' => $school->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $this->assertGreaterThan(0, SchoolModule::where('school_id', $school->id)->count());
    }

    public function test_school_provision_rejects_duplicate_slug(): void
    {
        School::create([
            'name' => 'Existing',
            'slug' => 'dup',
            'status' => 'active',
        ]);

        $this->artisan('school:provision', [
            'name' => 'Dup',
            'slug' => 'dup',
            'email' => 'dup@test.mg',
            '--password' => 'Password123!',
        ])->assertExitCode(1);
    }
}
