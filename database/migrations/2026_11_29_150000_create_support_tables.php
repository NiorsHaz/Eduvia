<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            // iep | counselling | gifted | language | temporary
            $table->string('type', 20);
            // draft | active | under_review | closed
            $table->string('status', 20)->default('draft');
            $table->date('started_on');
            $table->date('review_on')->nullable();
            $table->foreignId('owner_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            // Never returned without support.confidential.
            $table->text('confidential_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'status']);
            $table->index('review_on');
        });

        Schema::create('support_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_plan_id')->constrained('support_plans')->cascadeOnDelete();
            $table->string('description', 200);
            $table->string('target', 120)->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->date('reviewed_on')->nullable();
            $table->timestamps();
        });

        Schema::create('support_accommodations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_plan_id')->constrained('support_plans')->cascadeOnDelete();
            // extended_time | reader | rest_breaks | assistive_tech | modified_material
            $table->string('type', 30);
            // exams | classwork | both
            $table->string('applies_to', 20)->default('exams');
            $table->string('note', 160)->nullable();
            $table->timestamps();

            // The same accommodation is not listed twice on one plan.
            $table->unique(['support_plan_id', 'type', 'applies_to']);
        });

        Schema::create('counselling_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('counsellor_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->date('held_at');
            $table->string('topic', 160);
            // Confidential: only support.confidential returns it.
            $table->text('confidential_summary')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'held_at']);
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('service', 60);
            $table->string('external_contact', 160)->nullable();
            $table->date('referred_on');
            // open | in_progress | closed | cancelled
            $table->string('status', 20)->default('open');
            $table->text('outcome')->nullable();
            $table->date('closed_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'status']);
        });

        Schema::create('immunizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('vaccine', 80);
            $table->string('dose', 20)->nullable();
            $table->date('administered_on');
            $table->string('provider', 120)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['student_id', 'administered_on']);
        });

        Schema::create('medication_administrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('medication', 100);
            $table->string('dose', 40);
            $table->dateTime('given_at');
            $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['student_id', 'given_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medication_administrations');
        Schema::dropIfExists('immunizations');
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('counselling_sessions');
        Schema::dropIfExists('support_accommodations');
        Schema::dropIfExists('support_goals');
        Schema::dropIfExists('support_plans');
    }
};
