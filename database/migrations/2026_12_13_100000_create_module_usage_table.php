<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('module');
            $table->string('metric');
            $table->unsignedBigInteger('count')->default(0);
            $table->date('period');
            $table->timestamps();

            $table->unique(['school_id', 'module', 'metric', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_usage');
    }
};
