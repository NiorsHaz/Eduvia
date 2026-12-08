<?php

use App\Models\Campus;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\PermissionSync;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Spatie\Permission\Models\Role;

Artisan::command('permissions:sync', function () {
    PermissionSync::sync();

    $this->info('Permissions and role matrix synchronised.');
})->purpose('Create every permission and sync the role matrix (idempotent)');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('comms:dispatch', function (NotificationService $notifications) {
    $totalReminders = 0;
    $totalAnnouncements = 0;

    // Scheduled work must run for every usable school, not only the default
    // one: each school has its own tenant context and its own outbox.
    $context = app(TenantContext::class);
    $previous = $context->school();

    $schools = School::query()->usable()->orderBy('id')->get();

    if ($schools->isEmpty()) {
        $this->warn('No usable schools found; nothing to dispatch.');

        return 0;
    }

    foreach ($schools as $school) {
        app(TenantContext::class)->set($school);

        $reminders = $notifications->sendDueReminders();
        $announcements = $notifications->publishDueAnnouncements();

        $totalReminders += $reminders;
        $totalAnnouncements += $announcements;

        $this->line("[{$school->slug}] Relances : {$reminders} · Annonces : {$announcements}");
    }

    if ($previous) {
        $context->set($previous);
    } else {
        $context->clear();
    }

    $this->info("Total — Relances de frais : {$totalReminders} · Annonces publiées : {$totalAnnouncements}");
})->purpose('Queue due fee reminders and release scheduled announcements for every school');

Artisan::command('school:provision {name} {slug} {email} {--password=}', function () {
    $name = (string) $this->argument('name');
    $slug = (string) $this->argument('slug');
    $email = (string) $this->argument('email');
    $password = (string) ($this->option('password') ?: $this->secret('Admin password'));

    if (School::query()->where('slug', $slug)->exists()) {
        $this->error("A school with slug '{$slug}' already exists.");

        return 1;
    }

    if (User::query()->where('email', $email)->exists()) {
        $this->error("A user with email '{$email}' already exists.");

        return 1;
    }

    $school = School::create([
        'name' => $name,
        'slug' => $slug,
        'status' => 'trial',
        'timezone' => config('school.timezone', 'Indian/Antananarivo'),
        'currency' => config('school.currency', 'MGA'),
        'trial_ends_at' => now()->addDays(30),
    ]);

    app(TenantContext::class)->set($school);

    $campus = Campus::create([
        'school_id' => $school->id,
        'name' => $name.' — Campus principal',
        'code' => strtoupper(substr($slug, 0, 6)),
    ]);

    SchoolProfile::currentOrCreate();

    (new ReferenceSeeder)->run();

    foreach (array_keys(config('modules.modules', [])) as $module) {
        DB::table('school_modules')->insertOrIgnore([
            'school_id' => $school->id,
            'module' => $module,
            'enabled' => true,
            'enabled_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $user = User::create([
        'name' => 'Administrateur',
        'email' => $email,
        'password' => Hash::make($password),
        'status' => 'active',
        'default_school_id' => $school->id,
        'must_change_password' => true,
    ]);

    SchoolMembership::create([
        'school_id' => $school->id,
        'user_id' => $user->id,
        'status' => 'active',
        'joined_at' => now(),
    ]);

    $role = Role::firstOrCreate(['name' => 'director', 'guard_name' => 'web']);
    $user->assignRole($role);

    $this->info("School '{$name}' ({$slug}) provisioned.");
    $this->info("Campus: {$campus->name}");
    $this->info("Admin: {$email} (must change password on first login)");

    return 0;
})->purpose('Provision a new school with a campus and an admin account');

Artisan::command('school:modules:backfill', function () {
    $modules = array_keys(config('modules.modules', []));
    $count = 0;

    foreach (School::query()->get() as $school) {
        foreach ($modules as $module) {
            $inserted = DB::table('school_modules')->insertOrIgnore([
                'school_id' => $school->id,
                'module' => $module,
                'enabled' => true,
                'enabled_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $count += $inserted;
        }
    }

    $this->info("Backfilled {$count} module rows.");

    return 0;
})->purpose('Create missing school_modules rows for every school');

// One daily pass: the unique reminder index makes a second run harmless.
Schedule::command('comms:dispatch')->dailyAt('07:00');
