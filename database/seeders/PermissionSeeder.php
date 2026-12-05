<?php

namespace Database\Seeders;

use App\Services\PermissionSync;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        PermissionSync::sync();
    }
}
