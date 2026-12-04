<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategic_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->unsignedSmallInteger('version')->default(1);
            $table->date('period_start');
            $table->date('period_end');
            $table->text('mission')->nullable();
            $table->text('vision')->nullable();
            $table->json('values')->nullable();
            // draft | approved | archived
            $table->string('status', 20)->default('draft');
            $table->date('approved_on')->nullable();
            $table->foreignId('board_approval_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('supersedes_id')->nullable()->constrained('strategic_plans')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['name', 'version']);
            $table->index(['status', 'period_start']);
        });

        Schema::create('strategic_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('strategic_plan_id')->constrained('strategic_plans')->cascadeOnDelete();
            $table->string('title', 160);
            // attendance_rate | pass_rate | graduation_rate | discipline_rate | budget_variance
            $table->string('metric', 40);
            // up | down — which way the number has to move to reach the target.
            $table->string('direction', 10)->default('up');
            $table->decimal('baseline', 8, 2)->nullable();
            $table->decimal('target', 8, 2);
            $table->foreignId('owner_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->timestamps();

            $table->index(['strategic_plan_id', 'metric']);
        });

        Schema::create('goal_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('strategic_goal_id')->constrained('strategic_goals')->cascadeOnDelete();
            // A free quarterly label such as 2026-T1, or the term name.
            $table->string('period', 20);
            $table->foreignId('term_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('value', 8, 2);
            $table->text('note')->nullable();
            $table->date('recorded_on');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['strategic_goal_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_progress');
        Schema::dropIfExists('strategic_goals');
        Schema::dropIfExists('strategic_plans');
    }
};
