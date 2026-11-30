<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discipline_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            // 1 reminder · 2 warning · 3 serious · 4 critical
            $table->unsignedTinyInteger('severity')->default(1);
            // Consequences the rules allow for this category; empty means any.
            $table->json('allowed_consequences')->nullable();
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('discipline_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('discipline_category_id')->constrained('discipline_categories')->restrictOnDelete();
            $table->foreignId('reported_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->dateTime('occurred_at');
            $table->string('location', 80)->nullable();
            $table->text('description');
            $table->text('witnesses')->nullable();
            // open | under_review | decided | appealed | closed
            $table->string('status', 20)->default('open');
            $table->foreignId('term_id')->nullable()->constrained('terms')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'occurred_at']);
            $table->index(['status', 'occurred_at']);
        });

        Schema::create('discipline_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discipline_incident_id')->constrained('discipline_incidents')->cascadeOnDelete();
            // conversation | parent_contact | detention | restorative | suspension | expulsion
            $table->string('type', 20);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            // Due process: suspension and heavier cannot be decided before these.
            $table->dateTime('notice_sent_at')->nullable();
            $table->dateTime('response_at')->nullable();
            // An expulsion needs a second approver, never the deciding user.
            $table->foreignId('second_approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('second_approved_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['discipline_incident_id', 'decided_at']);
        });

        Schema::create('discipline_appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discipline_action_id')->constrained('discipline_actions')->cascadeOnDelete();
            $table->foreignId('lodged_by_guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->date('lodged_at');
            $table->text('grounds');
            $table->text('outcome')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();

            $table->index(['discipline_action_id', 'lodged_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discipline_appeals');
        Schema::dropIfExists('discipline_actions');
        Schema::dropIfExists('discipline_incidents');
        Schema::dropIfExists('discipline_categories');
    }
};
