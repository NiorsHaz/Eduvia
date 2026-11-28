<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('policies', function (Blueprint $table) {
            $table->id();
            $table->string('title', 180);
            // governance | academic | finance | hr | safety | data
            $table->string('category', 30)->default('governance');
            $table->foreignId('owner_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->date('approved_on')->nullable();
            $table->date('review_due_on')->nullable();
            // draft | active | under_review | archived
            $table->string('status', 20)->default('draft');
            $table->unsignedSmallInteger('current_version')->default(0);
            $table->timestamps();

            $table->index(['status', 'review_due_on']);
        });

        Schema::create('policy_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_id')->constrained('policies')->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->text('summary')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('approved_on');
            $table->timestamps();

            // The history is append-only: one row per approved version, forever.
            $table->unique(['policy_id', 'version']);
        });

        Schema::create('compliance_items', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('authority', 160)->nullable();
            $table->date('due_on');
            // once | annual | termly | quarterly | monthly
            $table->string('recurrence', 20)->default('annual');
            $table->foreignId('owner_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            // pending | in_progress | done
            $table->string('status', 20)->default('pending');
            $table->date('completed_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('due_on');
        });

        Schema::create('insurance_policies', function (Blueprint $table) {
            $table->id();
            // property | liability | accident | health | other
            $table->string('type', 30);
            $table->string('provider', 120);
            $table->unsignedBigInteger('cover_amount')->default(0);
            $table->date('expires_on');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();

            $table->index('expires_on');
        });

        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            // photo | media | medical | trip | data_sharing
            $table->string('purpose', 30);
            $table->foreignId('granted_by_guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->date('granted_at');
            $table->date('withdrawn_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            // One live consent row per child and purpose; withdrawal updates it.
            $table->unique(['student_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consents');
        Schema::dropIfExists('insurance_policies');
        Schema::dropIfExists('compliance_items');
        Schema::dropIfExists('policy_versions');
        Schema::dropIfExists('policies');
    }
};
