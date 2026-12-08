<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('school_modules');
    }

    public function down(): void
    {
        // Not recreating; legacy table deprecated.
    }
};
