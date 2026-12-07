<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 0 of multi-tenancy: the platform tables. No tenant table is touched yet
 * (no school_id columns), so the existing single-school install keeps running:
 * the school it already has becomes the first `schools` row and every account
 * that exists today becomes a member of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('legal_name')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->nullable()->constrained('school_groups')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('legal_name', 180)->nullable();
            $table->string('timezone', 60)->default('Indian/Antananarivo');
            $table->string('currency', 3)->default('MGA');
            $table->string('locale', 5)->default('fr');
            $table->string('status', 20)->default('active');
            $table->timestamp('trial_ends_at')->nullable();
            $table->string('data_region', 40)->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('status');
        });

        Schema::create('school_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('active');
            $table->string('job_title')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('group_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('school_groups')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('auditor');
            $table->timestamps();
            $table->unique(['group_id', 'user_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            // SQLite cannot add a foreign key to an existing table; resolution
            // only needs the index, and schools:purge clears the column first.
            $table->unsignedBigInteger('default_school_id')->nullable()->index();
        });

        $this->adoptExistingSchool();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['default_school_id']);
            $table->dropColumn('default_school_id');
        });

        Schema::dropIfExists('group_user');
        Schema::dropIfExists('school_user');
        Schema::dropIfExists('schools');
        Schema::dropIfExists('school_groups');
    }

    /**
     * Turn the current install into school number one, using the identity it
     * already prints (school_profiles) and attaching every existing account.
     */
    private function adoptExistingSchool(): void
    {
        $profile = Schema::hasTable('school_profiles')
            ? DB::table('school_profiles')->orderBy('id')->first()
            : null;

        $name = (string) ($profile?->short_name ?: $profile?->legal_name ?: config('school.name'));
        $slug = Str::slug($name) ?: 'ecole';

        $schoolId = DB::table('schools')->where('slug', $slug)->value('id');

        if (! $schoolId) {
            $schoolId = DB::table('schools')->insertGetId([
                'name' => $name,
                'slug' => $slug,
                'legal_name' => $profile?->legal_name,
                'timezone' => $profile?->timezone ?: config('school.timezone'),
                'currency' => $profile?->currency ?: config('school.currency'),
                'locale' => 'fr',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $now = now();

        DB::table('users')->orderBy('id')->chunkById(500, function ($users) use ($schoolId, $now) {
            $rows = [];

            foreach ($users as $user) {
                $rows[] = [
                    'school_id' => $schoolId,
                    'user_id' => $user->id,
                    'status' => 'active',
                    'joined_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('school_user')->insertOrIgnore($rows);
            }
        });

        DB::table('users')->whereNull('default_school_id')->update(['default_school_id' => $schoolId]);
    }
};
