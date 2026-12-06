<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\GuardsDemoData;
use App\Models\Drill;
use App\Models\EmergencyPlan;
use App\Models\SafeguardingCheck;
use App\Models\SafetyIncident;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\SafetyService;
use Illuminate\Database\Seeder;

class SafetySeeder extends Seeder
{
    use GuardsDemoData;

    public function run(): void
    {
        $this->guardDemoData();

        if (EmergencyPlan::query()->exists() || ! Staff::query()->exists()) {
            return;
        }

        $plans = [
            ['type' => 'fire', 'title' => 'Plan incendie — évacuation et points de rassemblement', 'version' => 3, 'approved_on' => today()->subMonths(8)->toDateString(), 'reviewed_on' => today()->subMonths(2)->toDateString()],
            ['type' => 'lockdown', 'title' => 'Plan confinement — intrusion et menace externe', 'version' => 2, 'approved_on' => today()->subMonths(10)->toDateString(), 'reviewed_on' => today()->subMonths(3)->toDateString()],
            ['type' => 'evacuation', 'title' => 'Évacuation — séisme et effondrement partiel', 'version' => 1, 'approved_on' => today()->subMonths(14)->toDateString(), 'reviewed_on' => null],
            ['type' => 'medical', 'title' => 'Urgence médicale — prise en charge et transport', 'version' => 1, 'approved_on' => today()->subMonths(6)->toDateString(), 'reviewed_on' => today()->subMonths(1)->toDateString()],
            ['type' => 'reunification', 'title' => 'Regroupement des familles après évacuation', 'version' => 1, 'approved_on' => null, 'reviewed_on' => null, 'notes' => 'En attente de validation du conseil d’établissement.'],
        ];

        foreach ($plans as $plan) {
            EmergencyPlan::create($plan);
        }

        $safety = app(SafetyService::class);
        $actor = User::query()->orderBy('id')->first();

        if ($actor) {
            $safety->recordDrill([
                'type' => 'fire',
                'held_at' => now()->subMonths(2)->setTime(10, 0)->toDateTimeString(),
                'duration_minutes' => 14,
                'participants' => 412,
                'findings' => 'Évacuation complète en 14 minutes. La sortie est du bâtiment B s’est encombrée ; deux extincteurs du premier étage sont à remplacer.',
            ], $actor);

            $safety->recordDrill([
                'type' => 'lockdown',
                'scheduled_on' => today()->addDays(18)->toDateString(),
                'findings' => 'Exercice de confinement programmé avec la gendarmerie ; consignes à rappeler en classe avant l’exercice.',
            ], $actor);
        }

        $staff = Staff::query()->orderBy('id')->limit(4)->get();
        $host = $staff->first();

        Visitor::create([
            'name' => 'Hery Randrianasolo',
            'organisation' => 'Ministère de l’Éducation',
            'purpose' => 'Inspection pédagogique',
            'phone' => '034 12 345 67',
            'badge_number' => 'V-014',
            'host_staff_id' => $host?->id,
            'checked_in_at' => now()->subHours(2),
            'signed_in_by' => $actor?->id,
        ]);

        Visitor::create([
            'name' => 'Soa Rasoanaivo',
            'organisation' => 'Laboratoire Hasina',
            'purpose' => 'Livraison de matériel de laboratoire',
            'badge_number' => 'V-013',
            'host_staff_id' => $staff->get(1)?->id,
            'checked_in_at' => now()->subDay()->setTime(9, 15),
            'checked_out_at' => now()->subDay()->setTime(10, 5),
            'signed_in_by' => $actor?->id,
        ]);

        Visitor::create([
            'name' => 'Miora Andriamamy',
            'purpose' => 'Rendez-vous avec la direction',
            'badge_number' => 'V-012',
            'checked_in_at' => now()->subDays(3)->setTime(14, 30),
            'checked_out_at' => now()->subDays(3)->setTime(15, 20),
            'signed_in_by' => $actor?->id,
        ]);

        SafetyIncident::create([
            'type' => 'injury',
            'severity' => 2,
            'occurred_at' => now()->subDays(5)->setTime(11, 20),
            'reported_by_user_id' => $actor?->id,
            'description' => 'Chute dans l’escalier du bâtiment A pendant la récréation ; entorse de la cheville, famille prévenue.',
            'actions_taken' => 'Élève conduit à l’infirmerie, escalier balisé, garde renforcée à la récréation.',
            'status' => 'closed',
        ]);

        SafetyIncident::create([
            'type' => 'intrusion',
            'severity' => 4,
            'occurred_at' => now()->subDays(2)->setTime(19, 40),
            'reported_by_user_id' => $actor?->id,
            'description' => 'Tentative d’intrusion par le portail arrière après la fermeture ; le gardien a alerté la gendarmerie.',
            'authority_notified_at' => now()->subDays(2)->setTime(19, 55),
            'actions_taken' => 'Portail réparé, rondes de nuit renforcées, dépôt de plainte effectué.',
            'status' => 'investigating',
        ]);

        SafetyIncident::create([
            'type' => 'bullying',
            'severity' => 3,
            'occurred_at' => now()->subDay()->setTime(13, 10),
            'reported_by_user_id' => $actor?->id,
            'description' => 'Harcèlement signalé entre élèves de la même classe ; entretiens en cours avec les familles.',
            'status' => 'open',
        ]);

        foreach ($staff as $index => $member) {
            SafeguardingCheck::create([
                'staff_id' => $member->id,
                'type' => 'criminal_record',
                'checked_on' => today()->subYears(2)->toDateString(),
                // The second member's record has lapsed, the third never had one.
                'expires_on' => $index === 1 ? today()->subMonth()->toDateString() : today()->addYear()->toDateString(),
                'recorded_by' => $actor?->id,
            ]);

            if ($index !== 2) {
                SafeguardingCheck::create([
                    'staff_id' => $member->id,
                    'type' => 'child_protection',
                    'checked_on' => today()->subYear()->toDateString(),
                    'expires_on' => today()->addMonths(11)->toDateString(),
                    'recorded_by' => $actor?->id,
                ]);
            }
        }
    }
}
