<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60);
            $table->string('channel', 20);
            $table->string('locale', 5)->default('fr');
            $table->string('subject')->nullable();
            $table->text('body');
            $table->boolean('is_approved')->default(false);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['key', 'channel', 'locale']);
            $table->index(['is_approved', 'channel']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20)->default('portal');
            $table->string('recipient_type', 20)->nullable();
            $table->unsignedBigInteger('recipient_id')->nullable();
            $table->string('address')->nullable();
            $table->string('template_key', 60)->nullable();
            $table->string('subject')->nullable();
            $table->text('body');
            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->nullableMorphs('related');
            $table->string('dedupe_key')->nullable()->unique();
            $table->timestamps();

            $table->index(['status', 'channel']);
            $table->index(['recipient_type', 'recipient_id']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->text('body');
            $table->string('channel', 20)->default('portal');
            $table->string('audience_type', 20);
            $table->string('audience_ref', 100);
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('attachment_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamps();

            $table->index(['audience_type', 'audience_ref']);
            $table->index('published_at');
        });

        // A queued reminder is traceable to the outbox row that carries it.
        Schema::table('reminder_log', function (Blueprint $table) {
            $table->foreignId('message_id')->nullable()->constrained('messages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reminder_log', function (Blueprint $table) {
            $table->dropConstrainedForeignId('message_id');
        });

        Schema::dropIfExists('announcements');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('message_templates');
    }
};
