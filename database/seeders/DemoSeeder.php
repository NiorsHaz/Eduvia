<?php

namespace Database\Seeders;

use App\Models\Campus;
use Database\Seeders\Concerns\GuardsDemoData;
use Database\Seeders\Concerns\ResolvesTenantSchool;
use Illuminate\Database\Seeder;

/**
 * The whole demo in one run: reference data, the school itself, and one seeder
 * per feature area. Meant for a fresh database (`migrate:fresh --seed`);
 * SchoolSeeder inserts its rows rather than upserting them, so it is skipped
 * when the demo campus already exists. Every feature seeder below guards on
 * its own table and can therefore run again safely.
 */
class DemoSeeder extends Seeder
{
    use GuardsDemoData;
    use ResolvesTenantSchool;

    public function run(): void
    {
        $this->guardDemoData();

        $this->tenantSchoolId();

        $this->call([
            PermissionSeeder::class,
            ReferenceSeeder::class,
        ]);

        if (! Campus::query()->exists()) {
            // Also seeds governance and compliance.
            $this->call(SchoolSeeder::class);
        }

        $this->call([
            DisciplineSeeder::class,
            EquitySeeder::class,
            StudentServicesSeeder::class,
            SafetySeeder::class,
            FacilitySeeder::class,
            ActivitySeeder::class,
            PortalSeeder::class,
            StrategySeeder::class,
            CommunicationSeeder::class,
        ]);
    }
}
