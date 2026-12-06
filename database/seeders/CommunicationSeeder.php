<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\GuardsDemoData;
use App\Models\Announcement;
use App\Models\Classroom;
use App\Models\Level;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Seeder;

class CommunicationSeeder extends Seeder
{
    use GuardsDemoData;

    public function run(): void
    {
        $this->guardDemoData();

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

        $comms = app(NotificationService::class);

        $comms->publishAnnouncement([
            'title' => 'Réunion des parents',
            'body' => 'La réunion des parents se tiendra samedi à 9h dans la cour principale.',
            'channel' => 'portal',
            'audience_type' => 'class',
            'audience_ref' => (string) $classroom->id,
        ], $actor);

        $level = Level::query()->orderBy('id')->first();

        if ($level) {
            $comms->publishAnnouncement([
                'title' => 'Sortie pédagogique — autorisation à signer',
                'body' => 'La sortie au musée national est confirmée. Merci de signer l’autorisation dans le carnet avant vendredi.',
                'channel' => 'portal',
                'audience_type' => 'level',
                'audience_ref' => (string) $level->id,
            ], $actor);
        }

        // Deliver the first announcement through the real path, so the outbox shows
        // sent rows beside the queued ones instead of a single grey status.
        $first = Announcement::query()->orderBy('id')->first();

        if ($first) {
            foreach (Message::query()
                ->where('related_type', $first->getMorphClass())
                ->where('related_id', $first->id)
                ->pluck('id') as $messageId) {
                try {
                    $comms->deliver($messageId);
                } catch (\Throwable $e) {
                    break;
                }
            }
        }

        // Scheduled, not sent: the outbox shows a queued announcement beside the sent ones.
        $comms->publishAnnouncement([
            'title' => 'Réunion trimestrielle des parents',
            'body' => 'La réunion de fin de trimestre aura lieu le samedi 20 décembre à 9h en salle polyvalente.',
            'channel' => 'portal',
            'audience_type' => 'role',
            'audience_ref' => 'guardian',
            'publish_at' => now()->addDays(3),
        ], $actor);
    }
}
