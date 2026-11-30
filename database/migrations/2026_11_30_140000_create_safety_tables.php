<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emergency_plans', function (Blueprint $table) {
            $table->id();
            // fire | lockdown | shelter | evacuation | medical | reunification
            $table->string('type', 20);
            $table->string('title', 120);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->date('approved_on')->nullable();
            $table->date('reviewed_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'version']);
        });

        Schema::create('drills', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            // A drill is scheduled on a calendar period, then held and written up.
            $table->date('scheduled_on')->nullable();
            $table->dateTime('held_at')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedInteger('participants')->nullable();
            $table->text('findings')->nullable();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('calendar_period_id')->nullable()->constrained('calendar_periods')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('held_at');
        });

        Schema::create('visitors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('organisation', 120)->nullable();
            $table->string('purpose', 160);
            $table->string('phone', 40)->nullable();
            $table->string('badge_number', 40)->nullable();
            $table->foreignId('host_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->dateTime('checked_in_at');
            $table->dateTime('checked_out_at')->nullable();
            $table->foreignId('signed_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('checked_out_at');
        });

        Schema::create('safety_incidents', function (Blueprint $table) {
            $table->id();
            // injury | violence | bullying | intrusion | fire | medical | property | other
            $table->string('type', 30);
            // 1 near miss · 2 minor · 3 serious · 4 critical
            $table->unsignedTinyInteger('severity')->default(2);
            $table->dateTime('occurred_at');
            $table->foreignId('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reported_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            // Detail is safeguarding material: only safety.safeguarding reads it.
            $table->text('description')->nullable();
            $table->dateTime('authority_notified_at')->nullable();
            $table->text('actions_taken')->nullable();
            $table->string('status', 20)->default('open');
            $table->timestamps();

            $table->index(['occurred_at', 'severity']);
        });

        Schema::create('safeguarding_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            // criminal_record | child_protection | references | qualification
            $table->string('type', 30);
            $table->date('checked_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['staff_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('safeguarding_checks');
        Schema::dropIfExists('safety_incidents');
        Schema::dropIfExists('visitors');
        Schema::dropIfExists('drills');
        Schema::dropIfExists('emergency_plans');
    }
};
