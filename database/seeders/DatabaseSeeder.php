<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // One command, one complete demo database: `migrate:fresh --seed`.
        if (DemoSeeder::demoDataAllowed()) {
            $this->call(DemoSeeder::class);

            return;
        }

        // A real deployment still needs its permissions and reference tables,
        // and gets nothing else from a plain `db:seed`.
        $this->call([
            PermissionSeeder::class,
            ReferenceSeeder::class,
        ]);
    }
}
