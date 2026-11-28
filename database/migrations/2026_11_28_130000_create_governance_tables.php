<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('governing_bodies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            // board | trustees | governors | advisory
            $table->string('type', 30)->default('board');
            $table->unsignedSmallInteger('term_length_years')->default(3);
            $table->text('bylaws')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('governing_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('body_id')->constrained('governing_bodies')->cascadeOnDelete();
            // Internal members point at staff; external members are named here only.
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('full_name', 120)->nullable();
            // chair | vice | secretary | member
            $table->string('role', 20)->default('member');
            $table->date('term_start');
            $table->date('term_end')->nullable();
            $table->boolean('is_voting')->default(true);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['body_id', 'term_end']);
        });

        Schema::create('committees', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->text('purpose')->nullable();
            $table->foreignId('owner_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('committee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('committee_id')->constrained('committees')->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            // chair | secretary | member
            $table->string('role', 20)->default('member');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['committee_id', 'staff_id']);
        });

        Schema::create('committee_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('committee_id')->constrained('committees')->cascadeOnDelete();
            $table->date('held_at');
            $table->text('agenda')->nullable();
            $table->text('minutes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['committee_id', 'held_at']);
        });

        Schema::create('decision_rights', function (Blueprint $table) {
            $table->id();
            // finance | academics | staffing | admissions | safeguarding | facilities
            $table->string('area', 40);
            $table->string('decision', 160);
            $table->string('deciding_role', 60);
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['area', 'decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('decision_rights');
        Schema::dropIfExists('committee_meetings');
        Schema::dropIfExists('committee_members');
        Schema::dropIfExists('committees');
        Schema::dropIfExists('governing_members');
        Schema::dropIfExists('governing_bodies');
    }
};
