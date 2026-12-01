<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            // repair | cleaning | safety | electrical | plumbing | furniture | other
            $table->string('category', 30)->default('repair');
            // low | normal | urgent — an overdue order is escalated to urgent.
            $table->string('priority', 10)->default('normal');
            // open | assigned | in_progress | done | verified
            $table->string('status', 20)->default('open');
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('building_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->foreignId('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->dateTime('opened_at');
            $table->date('due_on')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->unsignedBigInteger('cost_amount')->nullable();
            $table->text('completion_note')->nullable();
            $table->text('verification_note')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_on']);
        });

        Schema::create('maintenance_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            // fire_extinguisher | generator | boiler | roof | water_tank | lift | laboratory | other
            $table->string('asset_type', 40)->default('other');
            $table->string('asset_ref', 80)->nullable();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            // weekly | monthly | termly | annual
            $table->string('frequency', 20)->default('annual');
            $table->date('next_due_on');
            $table->foreignId('assigned_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('next_due_on');
        });

        Schema::create('facility_inspections', function (Blueprint $table) {
            $table->id();
            // fire | electrical | water | structural | lab
            $table->string('type', 20);
            $table->string('authority', 160)->nullable();
            $table->date('inspected_on');
            $table->text('findings')->nullable();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->date('next_due_on')->nullable();
            // The next due date is mirrored on the compliance calendar.
            $table->foreignId('compliance_item_id')->nullable()->constrained('compliance_items')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('next_due_on');
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('tag', 60)->unique();
            $table->string('name', 120);
            // furniture | device | textbook | sports | other
            $table->string('category', 20)->default('furniture');
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->date('purchase_on')->nullable();
            $table->date('warranty_until')->nullable();
            // in_service | in_repair | retired
            $table->string('status', 20)->default('in_service');
            $table->unsignedBigInteger('value_amount')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['category', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
        Schema::dropIfExists('facility_inspections');
        Schema::dropIfExists('maintenance_tasks');
        Schema::dropIfExists('work_orders');
    }
};
