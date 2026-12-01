<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            // sport | club | trip | event
            $table->string('type', 20)->default('club');
            $table->string('title', 160);
            $table->foreignId('term_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('advisor_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('charter_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->unsignedInteger('capacity')->nullable();
            $table->unsignedBigInteger('fee_amount')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['type', 'is_active']);
        });

        Schema::create('activity_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // member | captain
            $table->string('role', 20)->default('member');
            $table->date('joined_on');
            $table->date('left_on')->nullable();
            $table->boolean('eligibility_ok')->nullable();
            $table->string('ineligibility_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['activity_id', 'student_id']);
            $table->index(['student_id', 'left_on']);
        });

        Schema::create('activity_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('location', 160)->nullable();
            $table->string('transport_mode', 40)->nullable();
            $table->foreignId('risk_assessment_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->boolean('consents_required')->default(true);
            // planned | ready | held | cancelled
            $table->string('status', 20)->default('planned');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['activity_id', 'starts_at']);
            $table->index('status');
        });

        Schema::create('activity_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('activity_events')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->cascadeOnDelete();
            $table->dateTime('signed_at');
            $table->text('medical_snapshot')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'student_id']);
        });

        // Cost centre link on expenses.
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('activity_id')->nullable()->constrained('activities')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('activity_id');
        });

        Schema::dropIfExists('activity_consents');
        Schema::dropIfExists('activity_events');
        Schema::dropIfExists('activity_members');
        Schema::dropIfExists('activities');
    }
};