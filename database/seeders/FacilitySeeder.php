<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\MaintenanceTask;
use App\Models\Room;
use App\Models\Staff;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\FacilityService;
use Database\Seeders\Concerns\GuardsDemoData;
use Illuminate\Database\Seeder;

class FacilitySeeder extends Seeder
{
    use GuardsDemoData;

    public function run(): void
    {
        $this->guardDemoData();

        if (WorkOrder::query()->exists() || ! Room::query()->exists()) {
            return;
        }

        $actor = User::query()->orderBy('id')->first();

        if (! $actor) {
            return;
        }

        $service = app(FacilityService::class);
        $rooms = Room::query()->orderBy('id')->get();
        $lab = $rooms->firstWhere('room_type', 'laboratory') ?? $rooms->first();
        $hall = $rooms->firstWhere('name', 'like', '%hall%') ?? $rooms->last();
        $staff = Staff::query()->orderBy('id')->limit(4)->get();
        $crew = $staff->first();

        $raise = function (array $data, array $steps = []) use ($service, $actor) {
            $order = $service->storeWorkOrder($data, $actor);

            foreach ($steps as $step) {
                $service->transition($order, $step, $actor);
            }

            return $order;
        };

        $raise([
            'title' => 'Fuite d’eau sous le lavabo du laboratoire',
            'category' => 'plumbing',
            'priority' => 'urgent',
            'room_id' => $lab?->id,
            'description' => 'Fuite lente repérée sous le lavabo ; un seau a été placé en attendant la réparation.',
            'due_on' => today()->subDays(2)->toDateString(),
        ]);

        $raise([
            'title' => 'Remplacer les néons de la salle 102',
            'category' => 'electrical',
            'priority' => 'normal',
            'room_id' => $rooms->get(1)?->id,
            'description' => 'Trois néons clignotent et gênent la lecture au tableau.',
            'due_on' => today()->addDays(6)->toDateString(),
        ], [
            ['to' => 'assigned', 'assigned_staff_id' => $crew?->id],
            ['to' => 'in_progress'],
        ]);

        $raise([
            'title' => 'Tables cassées en salle 201',
            'category' => 'furniture',
            'priority' => 'normal',
            'room_id' => $rooms->get(3)?->id,
            'description' => 'Deux tables bancales ; le menuisier doit remplacer les pieds.',
            'due_on' => today()->addDays(3)->toDateString(),
        ], [
            ['to' => 'assigned', 'assigned_staff_id' => $staff->get(1)?->id],
        ]);

        $raise([
            'title' => 'Nettoyage des vitres du hall',
            'category' => 'cleaning',
            'priority' => 'low',
            'room_id' => $hall?->id,
            'due_on' => today()->subDays(4)->toDateString(),
        ], [
            ['to' => 'assigned', 'assigned_staff_id' => $staff->get(2)?->id],
            ['to' => 'in_progress'],
            ['to' => 'done', 'completion_note' => 'Vitres intérieures et extérieures nettoyées, deux carreaux fêlés signalés.'],
        ]);

        $raise([
            'title' => 'Vérification des extincteurs du bâtiment principal',
            'category' => 'safety',
            'priority' => 'urgent',
            'building_id' => $rooms->first()?->building_id,
            'description' => 'Contrôle annuel confié à la société agréée.',
            'due_on' => today()->subDays(10)->toDateString(),
            'cost_amount' => 180000,
        ], [
            ['to' => 'assigned', 'assigned_staff_id' => $crew?->id],
            ['to' => 'in_progress'],
            ['to' => 'done', 'completion_note' => 'Douze extincteurs contrôlés, deux rechargeés, un remplacé.'],
            ['to' => 'verified', 'verification_note' => 'Attestation du prestataire classée au dossier sécurité.'],
        ]);

        $tasks = [
            ['title' => 'Contrôle du groupe électrogène', 'asset_type' => 'generator', 'asset_ref' => 'GE-01', 'frequency' => 'monthly', 'next_due_on' => today()->addDays(12)->toDateString(), 'assigned_staff_id' => $crew?->id],
            ['title' => 'Recharge des extincteurs', 'asset_type' => 'fire_extinguisher', 'frequency' => 'annual', 'next_due_on' => today()->addDays(45)->toDateString()],
            ['title' => 'Inspection de la toiture', 'asset_type' => 'roof', 'frequency' => 'termly', 'next_due_on' => today()->subDays(5)->toDateString(), 'notes' => 'Vérifier les gouttières avant la saison des pluies.'],
            ['title' => 'Nettoyage des châteaux d’eau', 'asset_type' => 'water_tank', 'frequency' => 'termly', 'next_due_on' => today()->addDays(28)->toDateString(), 'assigned_staff_id' => $staff->get(1)?->id],
        ];

        foreach ($tasks as $task) {
            MaintenanceTask::create($task);
        }

        $service->storeInspection([
            'type' => 'fire',
            'authority' => 'Commission de sécurité de Tananarive',
            'inspected_on' => today()->subDays(60)->toDateString(),
            'findings' => 'Dégagements conformes ; une sortie de secours du bâtiment B à débloquer.',
            'next_due_on' => today()->addDays(305)->toDateString(),
        ], $actor);

        $service->storeInspection([
            'type' => 'electrical',
            'authority' => 'Installateur agréé Jirama',
            'inspected_on' => today()->subDays(330)->toDateString(),
            'findings' => 'Tableau principal conforme, mise à la terre à vérifier au laboratoire.',
            'next_due_on' => today()->addDays(20)->toDateString(),
        ], $actor);

        $service->storeInspection([
            'type' => 'lab',
            'authority' => 'Laboratoire national de contrôle',
            'inspected_on' => today()->subDays(30)->toDateString(),
            'findings' => 'Hotte aspirante fonctionnelle, produits classés et étiquetés.',
            'next_due_on' => today()->addDays(150)->toDateString(),
        ], $actor);

        $assets = [
            ['tag' => 'INV-0001', 'name' => 'Vidéoprojecteur Epson', 'category' => 'device', 'room_id' => $rooms->get(1)?->id, 'purchase_on' => today()->subYears(2)->toDateString(), 'warranty_until' => today()->addMonths(2)->toDateString(), 'value_amount' => 1800000],
            ['tag' => 'INV-0002', 'name' => 'Ordinateur portable direction', 'category' => 'device', 'assigned_to_staff_id' => $crew?->id, 'purchase_on' => today()->subYear()->toDateString(), 'warranty_until' => today()->addMonths(10)->toDateString(), 'value_amount' => 2600000],
            ['tag' => 'INV-0003', 'name' => 'Table de laboratoire', 'category' => 'furniture', 'room_id' => $lab?->id, 'status' => 'in_repair', 'value_amount' => 420000],
            ['tag' => 'INV-0004', 'name' => 'Lot de manuels de mathématiques', 'category' => 'textbook', 'room_id' => $rooms->get(2)?->id, 'purchase_on' => today()->subMonths(8)->toDateString(), 'value_amount' => 650000, 'notes' => 'Trente exemplaires de seconde.'],
            ['tag' => 'INV-0005', 'name' => 'Buts de football', 'category' => 'sports', 'value_amount' => 900000],
            ['tag' => 'INV-0006', 'name' => 'Imprimante du secrétariat', 'category' => 'device', 'room_id' => $hall?->id, 'status' => 'retired', 'notes' => 'Hors service depuis la rentrée.'],
        ];

        foreach ($assets as $asset) {
            Asset::create($asset);
        }
    }
}
