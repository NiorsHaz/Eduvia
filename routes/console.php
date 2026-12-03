<?php

use App\Services\NotificationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('comms:dispatch', function (NotificationService $notifications) {
    $reminders = $notifications->sendDueReminders();
    $announcements = $notifications->publishDueAnnouncements();

    $this->info("Relances de frais : {$reminders} · Annonces publiées : {$announcements}");
})->purpose('Queue due fee reminders and release scheduled announcements');

// One daily pass: the unique reminder index makes a second run harmless.
Schedule::command('comms:dispatch')->dailyAt('07:00');
