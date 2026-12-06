<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // One command, one complete demo database: `migrate:fresh --seed`.
        $this->call(DemoSeeder::class);
    }
}
