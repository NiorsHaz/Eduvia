<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Asset;
use App\Models\FacilityInspection;
use App\Models\MaintenanceTask;
use App\Models\Room;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantNotResolved;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Area 12: the works register, preventive maintenance, technical inspections and
 * the asset inventory. A work order only moves forward one step at a time, and
 * finishing or signing off work requires the written note that proves it.
 */
class FacilityService
{
    /** Statuses a work order can move to from its current one. */
    public const TRANSITIONS = [
        'open' => ['assigned'],
        'assigned' => ['in_progress'],
        'in_progress' => ['done'],
        'done' => ['verified'],
        'verified' => [],
    ];

    public const INSPECTION_LABELS = [
        'fire' => 'incendie',
        'electrical' => 'électrique',
        'water' => 'eau',
        'structural' => 'structure',
        'lab' => 'laboratoire',
    ];

    /** A teaching week is forty one-hour periods; utilisation is measured against it. */
    private const WEEKLY_AVAILABLE_MINUTES = 2400;

    public function workOrders(): array
    {
        $this->escalateOverdue();

        return WorkOrder::query()
            ->with(['room:id,name', 'building:id,name', 'assignedStaff:id,first_name,last_name', 'reportedBy:id,name'])
            ->orderByRaw("CASE status WHEN 'verified' THEN 1 ELSE 0 END")
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END")
            ->orderBy('due_on')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (WorkOrder $order) => $this->workOrderPayload($order))
            ->all();
    }

    public function workOrderPayload(WorkOrder $order): array
    {
        $open = $order->open;
        $overdue = $open && $order->due_on !== null && $order->due_on->lt(today());

        return [
            'id' => $order->id,
            'title' => $order->title,
            'category' => $order->category,
            'priority' => $order->priority,
            'status' => $order->status,
            'room_id' => $order->room_id,
            'building_id' => $order->building_id,
            'location' => $order->room?->name ?? $order->building?->name ?? '—',
            'description' => $order->description,
            'assigned_staff_id' => $order->assigned_staff_id,
            'assigned_staff' => $order->assignedStaff?->full_name,
            'reported_by' => $order->reportedBy?->name,
            'opened_at' => $order->opened_at?->toDateTimeString(),
            'due_on' => $order->due_on?->toDateString(),
            'closed_at' => $order->closed_at?->toDateTimeString(),
            'cost_amount' => $order->cost_amount,
            'completion_note' => $order->completion_note,
            'verification_note' => $order->verification_note,
            'verified_at' => $order->verified_at?->toDateTimeString(),
            'overdue' => $overdue,
            'days_overdue' => $overdue ? (int) $order->due_on->diffInDays(today()) : 0,
            'next_status' => self::TRANSITIONS[$order->status][0] ?? null,
        ];
    }

    /** A work order is raised on a room or a building, never on nothing. */
    public function storeWorkOrder(array $data, User $actor): WorkOrder
    {
        if (blank($data['room_id'] ?? null) && blank($data['building_id'] ?? null)) {
            throw ValidationException::withMessages([
                'room_id' => 'Indiquez la salle ou le bâtiment concerné par le bon de travail.',
            ]);
        }

        $order = WorkOrder::create($data + [
            'status' => 'open',
            'priority' => $data['priority'] ?? 'normal',
            'opened_at' => now(),
            'reported_by_user_id' => $actor->id,
        ]);

        activity('facilities')
            ->performedOn($order)
            ->withProperties(['category' => $order->category, 'priority' => $order->priority, 'due_on' => $order->due_on?->toDateString()])
            ->log('work_order.raised');

        return $order;
    }

    /**
     * One step at a time: open → assigned → in_progress → done → verified.
     * Assigning needs a tradesperson, finishing needs a completion note and the
     * sign-off needs a verification note.
     */
    public function transition(WorkOrder $order, array $data, User $actor): WorkOrder
    {
        $from = $order->status;
        $to = $data['to'];

        if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            throw ValidationException::withMessages([
                'to' => "Un bon « {$from} » ne peut pas passer directement à « {$to} ».",
            ]);
        }

        if ($to === 'assigned' && blank($data['assigned_staff_id'] ?? $order->assigned_staff_id)) {
            throw ValidationException::withMessages([
                'assigned_staff_id' => 'Un bon assigné doit désigner la personne en charge.',
            ]);
        }

        if ($to === 'done' && blank($data['completion_note'] ?? $order->completion_note)) {
            throw ValidationException::withMessages([
                'completion_note' => 'Un travail terminé doit être décrit dans une note de clôture.',
            ]);
        }

        if ($to === 'verified' && blank($data['verification_note'] ?? $order->verification_note)) {
            throw ValidationException::withMessages([
                'verification_note' => 'La réception des travaux exige une note de vérification.',
            ]);
        }

        $changes = array_intersect_key($data, array_flip([
            'assigned_staff_id', 'priority', 'due_on', 'cost_amount', 'completion_note', 'verification_note',
        ]));
        $changes['status'] = $to;

        if ($to === 'verified') {
            $changes['verified_by'] = $actor->id;
            $changes['verified_at'] = now();
            $changes['closed_at'] = now();
        }

        $order->fill($changes)->save();

        activity('facilities')
            ->performedOn($order)
            ->withProperties(['from' => $from, 'to' => $to, 'priority' => $order->priority])
            ->log('work_order.transitioned');

        return $order;
    }

    /**
     * An order past its due date that nobody has closed is urgent, whatever was
     * recorded when it was raised. Each escalation is written to the audit trail.
     */
    private function escalateOverdue(): void
    {
        WorkOrder::query()
            ->where('status', '!=', 'verified')
            ->whereNotNull('due_on')
            ->whereDate('due_on', '<', today())
            ->where('priority', '!=', 'urgent')
            ->get()
            ->each(function (WorkOrder $order) {
                $previous = $order->priority;
                $order->forceFill(['priority' => 'urgent'])->save();

                activity('facilities')
                    ->performedOn($order)
                    ->withProperties(['from' => $previous, 'to' => 'urgent', 'reason' => 'overdue'])
                    ->log('work_order.escalated');
            });
    }

    /** Weekly room occupation against the timetable: the space-planning input. */
    public function utilisation(): array
    {
        $yearId = AcademicYear::query()->where('is_current', true)->value('id')
            ?? AcademicYear::query()->orderByDesc('start_date')->value('id');

        $tenantId = app(TenantContext::class)->id();

        $booked = DB::table('timetable_entries')
            ->where('school_id', $tenantId)
            ->when($yearId, fn ($query) => $query->where('academic_year_id', $yearId))
            ->whereNotNull('room_id')
            ->get(['room_id', 'start_time', 'end_time'])
            ->groupBy('room_id')
            ->map(fn ($entries) => (int) $entries->sum(
                fn ($entry) => Carbon::parse($entry->start_time)->diffInMinutes(Carbon::parse($entry->end_time)),
            ));

        $items = Room::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'room_type', 'capacity'])
            ->map(function (Room $room) use ($booked) {
                $minutes = $booked[$room->id] ?? 0;

                return [
                    'room_id' => $room->id,
                    'room' => $room->name,
                    'room_type' => $room->room_type,
                    'capacity' => $room->capacity,
                    'booked_minutes' => $minutes,
                    'booked_hours' => round($minutes / 60, 1),
                    'utilisation_percent' => (int) round($minutes / self::WEEKLY_AVAILABLE_MINUTES * 100),
                    // Capacity × booked hours: how many student-seats the room carries each week.
                    'seat_hours' => $room->capacity ? (int) round($minutes / 60 * $room->capacity) : null,
                ];
            })
            ->sortByDesc('utilisation_percent')
            ->values();

        return [
            'items' => $items->all(),
            'weekly_available_hours' => self::WEEKLY_AVAILABLE_MINUTES / 60,
            'average_utilisation' => $items->isEmpty() ? 0 : (int) round($items->avg('utilisation_percent')),
        ];
    }

    public function maintenance(): array
    {
        return MaintenanceTask::query()
            ->with('assignedStaff:id,first_name,last_name')
            ->orderBy('next_due_on')
            ->orderBy('title')
            ->get()
            ->map(fn (MaintenanceTask $task) => [
                'id' => $task->id,
                'title' => $task->title,
                'asset_type' => $task->asset_type,
                'asset_ref' => $task->asset_ref,
                'room_id' => $task->room_id,
                'frequency' => $task->frequency,
                'next_due_on' => $task->next_due_on?->toDateString(),
                'assigned_staff_id' => $task->assigned_staff_id,
                'assigned_staff' => $task->assignedStaff?->full_name,
                'is_active' => $task->is_active,
                'notes' => $task->notes,
                'overdue' => $task->is_active && $task->next_due_on->lt(today()),
                'due_soon' => $task->is_active
                    && $task->next_due_on->gte(today())
                    && $task->next_due_on->lte(today()->addDays(30)),
            ])->all();
    }

    public function storeMaintenance(array $data, User $actor): MaintenanceTask
    {
        $task = MaintenanceTask::create($data + ['is_active' => $data['is_active'] ?? true]);

        activity('facilities')
            ->performedOn($task)
            ->withProperties(['asset_type' => $task->asset_type, 'frequency' => $task->frequency, 'next_due_on' => $task->next_due_on?->toDateString()])
            ->log('maintenance_task.created');

        return $task;
    }

    public function updateMaintenance(MaintenanceTask $task, array $data, User $actor): MaintenanceTask
    {
        $task->fill($data)->save();

        activity('facilities')
            ->performedOn($task)
            ->withProperties(['fields' => array_keys($data), 'is_active' => $task->is_active])
            ->log('maintenance_task.updated');

        return $task;
    }

    public function inspections(): array
    {
        return FacilityInspection::query()
            ->with('recordedBy:id,name')
            ->orderByDesc('inspected_on')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (FacilityInspection $inspection) => [
                'id' => $inspection->id,
                'type' => $inspection->type,
                'authority' => $inspection->authority,
                'inspected_on' => $inspection->inspected_on?->toDateString(),
                'findings' => $inspection->findings,
                'next_due_on' => $inspection->next_due_on?->toDateString(),
                'compliance_item_id' => $inspection->compliance_item_id,
                'recorded_by' => $inspection->recordedBy?->name,
                'overdue' => $inspection->next_due_on !== null && $inspection->next_due_on->lt(today()),
                'due_soon' => $inspection->next_due_on !== null
                    && $inspection->next_due_on->gte(today())
                    && $inspection->next_due_on->lte(today()->addDays(30)),
            ])->all();
    }

    /**
     * A technical inspection with a next due date is a compliance obligation, so
     * it is mirrored on the compliance calendar in the same transaction.
     */
    public function storeInspection(array $data, User $actor): FacilityInspection
    {
        return DB::transaction(function () use ($data, $actor) {
            $inspection = FacilityInspection::create($data + ['recorded_by' => $actor->id]);

            if ($inspection->next_due_on !== null) {
                $label = self::INSPECTION_LABELS[$inspection->type] ?? $inspection->type;

                $inspection->compliance_item_id = DB::table('compliance_items')->insertGetId([
                    'school_id' => app(TenantContext::class)->id() ?? throw new TenantNotResolved('No tenant context.'),
                    'title' => 'Contrôle '.$label.($inspection->authority ? ' — '.$inspection->authority : ''),
                    'authority' => $inspection->authority,
                    'due_on' => $inspection->next_due_on->toDateString(),
                    'recurrence' => 'annual',
                    'status' => 'pending',
                    'notes' => 'Généré depuis le registre des contrôles techniques.',
                    'created_at' => now(),
                ]);

                $inspection->save();
            }

            activity('facilities')
                ->performedOn($inspection)
                ->withProperties(['type' => $inspection->type, 'next_due_on' => $inspection->next_due_on?->toDateString()])
                ->log('facility_inspection.recorded');

            return $inspection->fresh();
        });
    }

    public function assets(): array
    {
        return Asset::query()
            ->with(['room:id,name', 'assignedStaff:id,first_name,last_name'])
            ->orderBy('tag')
            ->limit(300)
            ->get()
            ->map(fn (Asset $asset) => [
                'id' => $asset->id,
                'tag' => $asset->tag,
                'name' => $asset->name,
                'category' => $asset->category,
                'room_id' => $asset->room_id,
                'room' => $asset->room?->name,
                'assigned_to_staff_id' => $asset->assigned_to_staff_id,
                'assigned_staff' => $asset->assignedStaff?->full_name,
                'purchase_on' => $asset->purchase_on?->toDateString(),
                'warranty_until' => $asset->warranty_until?->toDateString(),
                'status' => $asset->status,
                'value_amount' => $asset->value_amount,
                'notes' => $asset->notes,
                'warranty_expiring' => $asset->warranty_until !== null
                    && $asset->warranty_until->gte(today())
                    && $asset->warranty_until->lte(today()->addDays(90)),
            ])->all();
    }

    public function storeAsset(array $data, User $actor): Asset
    {
        $asset = Asset::create($data + ['status' => $data['status'] ?? 'in_service']);

        activity('facilities')
            ->performedOn($asset)
            ->withProperties(['tag' => $asset->tag, 'category' => $asset->category, 'room_id' => $asset->room_id])
            ->log('asset.created');

        return $asset;
    }

    public function updateAsset(Asset $asset, array $data, User $actor): Asset
    {
        $asset->fill($data)->save();

        activity('facilities')
            ->performedOn($asset)
            ->withProperties(['fields' => array_keys($data), 'status' => $asset->status])
            ->log('asset.updated');

        return $asset;
    }

    /** Dashboard tile: open orders and how many of them are past their date. */
    public function summaryCounts(): array
    {
        $open = WorkOrder::query()->where('status', '!=', 'verified');

        return [
            'open_orders' => (clone $open)->count(),
            'overdue_orders' => (clone $open)->whereNotNull('due_on')->whereDate('due_on', '<', today())->count(),
            'urgent_orders' => (clone $open)->where('priority', 'urgent')->count(),
            'inspections_due' => FacilityInspection::query()
                ->whereNotNull('next_due_on')
                ->whereBetween('next_due_on', [today()->toDateString(), today()->addDays(30)->toDateString()])
                ->count(),
        ];
    }
}
