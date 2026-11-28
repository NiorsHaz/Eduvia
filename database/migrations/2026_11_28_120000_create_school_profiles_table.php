<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_profiles', function (Blueprint $table) {
            $table->id();
            // Singleton guard: one school profile row, enforced by the database.
            $table->unsignedTinyInteger('singleton')->default(1)->unique();
            $table->string('legal_name', 180);
            $table->string('short_name', 80)->nullable();
            $table->string('school_type', 30)->default('private');
            $table->string('education_levels', 120)->nullable();
            $table->string('languages', 120)->nullable();
            $table->string('currency', 3)->default('MGA');
            $table->string('timezone', 60)->default('Indian/Antananarivo');
            $table->date('founded_on')->nullable();
            $table->string('legal_identifier', 60)->nullable();
            $table->string('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('website', 180)->nullable();
            $table->string('logo_path')->nullable();
            $table->text('mission')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_profiles');
    }
};
