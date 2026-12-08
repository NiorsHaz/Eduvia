<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TenantExistsRejectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('support.manage', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_another_schools_student_id_is_rejected(): void
    {
        $ownSchool = School::first();

        $otherSchool = School::create([
            'name' => 'École B',
            'slug' => 'ecole-b',
            'status' => 'active',
        ]);

        // Create a student that belongs to the other school.
        app(TenantContext::class)->set($otherSchool);
        $otherStudent = Student::create([
            'student_number' => 'STU-OTHER',
            'first_name' => 'Other',
            'last_name' => 'School',
            'date_of_birth' => '2010-01-01',
        ]);
        app(TenantContext::class)->set($ownSchool);

        $user = User::factory()->create(['status' => 'active']);
        $user->givePermissionTo('support.manage');

        SchoolMembership::create([
            'school_id' => $ownSchool->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/support/plans', [
            'student_id' => $otherStudent->id,
            'type' => 'iep',
            'status' => 'active',
            'started_on' => now()->subDays(1)->toDateString(),
        ])->assertStatus(422)
            ->assertJsonValidationErrors('student_id');
    }
}
