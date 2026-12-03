<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Classroom;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Seeder;

class CommunicationSeeder extends Seeder
{
    public function run(): void
    {
        if (MessageTemplate::query()->exists()) {
            return;
        }

        $templates = [
            ['key' => 'announcement', 'channel' => 'portal', 'subject' => '{{ title }}', 'body' => "{{ title }}\n\n{{ body }}"],
            ['key' => 'announcement', 'channel' => 'email', 'subject' => '{{ title }}', 'body' => "{{ title }}\n\n{{ body }}"],
            ['key' => 'invoice_reminder', 'channel' => 'portal', 'subject' => 'Rappel de scolarité', 'body' => 'Bonjour {{ guardian }}, la scolarité de {{ student }} présente un solde de {{ amount }} Ar (échéance {{ due_date }}).'],
            ['key' => 'invoice_reminder', 'channel' => 'sms', 'subject' => null, 'body' => 'Bonjour {{ guardian }}, solde de {{ student }} : {{ amount }} Ar. Échéance {{ due_date }}.'],
            ['key' => 'absence_alert', 'channel' => 'portal', 'subject' => 'Absence signalée', 'body' => '{{ student }} a été absent(e) le {{ date }}.'],
            ['key' => 'discipline_notice', 'channel' => 'portal', 'subject' => 'Notification disciplinaire', 'body' => 'Bonjour {{ guardian }}, un dossier disciplinaire concernant {{ student }} a été décidé le {{ date }}.'],
            ['key' => 'support_review', 'channel' => 'portal', 'subject' => 'Revue de plan de soutien', 'body' => 'La revue du plan de soutien de {{ student }} est due le {{ date }}.'],
            ['key' => 'policy_review', 'channel' => 'portal', 'subject' => 'Revue de politique', 'body' => 'La politique « {{ title }} » doit être revue le {{ date }}.'],
        ];

        foreach ($templates as $template) {
            MessageTemplate::create($template + [
                'locale' => 'fr',
                'is_approved' => true,
                'approved_at' => now(),
            ]);
        }

        $actor = User::query()->orderBy('id')->first();
        $classroom = Classroom::query()->orderBy('id')->first();

        if (! $actor || ! $classroom || Announcement::query()->exists()) {
            return;
        }

        app(NotificationService::class)->publishAnnouncement([
            'title' => 'Réunion des parents',
            'body' => 'La réunion des parents se tiendra samedi à 9h dans la cour principale.',
            'channel' => 'portal',
            'audience_type' => 'class',
            'audience_ref' => (string) $classroom->id,
        ], $actor);
    }
}
