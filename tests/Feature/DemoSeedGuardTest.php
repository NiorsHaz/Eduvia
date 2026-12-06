<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\DisciplineIncident;
use App\Models\FeeCategory;
use App\Models\SchoolProfile;
use App\Models\SettingDefinition;
use App\Models\Student;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\SchoolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DemoSeedGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeders_refuse_to_run_in_production(): void
    {
        app()['env'] = 'production';
        config(['demo.allow' => false]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('demonstration data');

        (new SchoolSeeder())->run();
    }

    public function test_a_deployment_can_opt_in_deliberately(): void
    {
        app()['env'] = 'production';
        config(['demo.allow' => true]);

        $this->assertTrue(DemoSeeder::demoDataAllowed());
    }

    public function test_local_and_testing_are_allowed_by_default(): void
    {
        config(['demo.allow' => false]);

        $this->assertTrue(DemoSeeder::demoDataAllowed());
    }

    public function test_a_production_db_seed_creates_reference_data_only(): void
    {
        app()['env'] = 'production';
        config(['demo.allow' => false]);

        // --force is what a deployment would pass; it must not change what is seeded.
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertExitCode(0);

        // No fake people or incidents, and no invented school to hang them on.
        $this->assertSame(0, Student::count());
        $this->assertSame(0, DisciplineIncident::count());
        $this->assertSame(0, Classroom::count());
        $this->assertSame(0, SchoolProfile::count());

        // The reference tables a real deployment needs are still created.
        $this->assertGreaterThan(0, SettingDefinition::count());
        $this->assertGreaterThan(0, FeeCategory::count());
    }
}
