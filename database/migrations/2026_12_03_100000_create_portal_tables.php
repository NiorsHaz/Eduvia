<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conference_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignId('term_id')->nullable()->constrained()->nullOnDelete();
            $table->date('conference_date');
            $table->time('start_time');
            $table->unsignedSmallInteger('duration_minutes')->default(15);
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->string('location', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['conference_date', 'is_active']);
        });

        Schema::create('conference_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('slot_id')->constrained('conference_slots')->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // booked | attended | cancelled | no_show
            $table->string('status', 20)->default('booked');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['slot_id', 'status']);
            $table->index(['guardian_id', 'status']);
        });

        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submitted_by_guardian')->constrained('guardians')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            // fees | academic | discipline | safety | other
            $table->string('category', 20);
            $table->text('description');
            // submitted | acknowledged | escalated | resolved | rejected
            $table->string('status', 20)->default('submitted');
            $table->timestamp('response_due_at')->nullable();
            $table->text('response')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'response_due_at']);
            $table->index('submitted_by_guardian');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaints');
        Schema::dropIfExists('conference_bookings');
        Schema::dropIfExists('conference_slots');
    }
};
