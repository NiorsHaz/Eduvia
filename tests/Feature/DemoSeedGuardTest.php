<?php

namespace Tests\Feature;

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
}
