<?php

use App\Models\School;
use App\Services\NotificationService;
use App\Services\PermissionSync;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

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

// One daily pass: the unique reminder index makes a second run harmless.
Schedule::command('comms:dispatch')->dailyAt('07:00');
