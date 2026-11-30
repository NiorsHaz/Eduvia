<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Drill;
use App\Models\EmergencyPlan;
use App\Models\SafeguardingCheck;
use App\Models\SafetyIncident;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Area 9: plans and drills, the visitor log, safety incidents and the
 * safeguarding file. Incident detail is safeguarding material, so the payload
 * withholds it unless the reader holds safety.safeguarding.
 */
class SafetyService
{
    public const TYPE_LABELS = [
        'fire' => 'incendie',
        'lockdown' => 'confinement',
        'shelter' => 'mise à l’abri',
        'evacuation' => 'évacuation',
        'medical' => 'urgence médicale',
        'reunification' => 'regroupement des familles',
    ];

    public function plans(): array
    {
        return EmergencyPlan::query()
            ->orderBy('type')
            ->orderByDesc('version')
            ->get()
            ->map(fn (EmergencyPlan $plan) => [
                'id' => $plan->id,
                'type' => $plan->type,
                'title' => $plan->title,
                'version' => $plan->version,
                'approved_on' => $plan->approved_on?->toDateString(),
                'reviewed_on' => $plan->reviewed_on?->toDateString(),
                'overdue_review' => $plan->reviewed_on === null
                    || $plan->reviewed_on->lt(today()->subMonths(12)),
                'notes' => $plan->notes,
            ])->all();
    }

    public function storePlan(array $data, User $actor): EmergencyPlan
    {
        $plan = EmergencyPlan::create($data + [
            'version' => $data['version'] ?? 1,
            'created_by' => $actor->id,
        ]);

        activity('safety')
            ->performedOn($plan)
            ->withProperties(['type' => $plan->type, 'version' => $plan->version])
            ->log('emergency_plan.created');

        return $plan;
    }

    public function updatePlan(EmergencyPlan $plan, array $data, User $actor): EmergencyPlan
    {
        $plan->fill($data)->save();

        activity('safety')
            ->performedOn($plan)
            ->withProperties(['fields' => array_keys($data), 'version' => $plan->version])
            ->log('emergency_plan.updated');

        return $plan;
    }

    public function drills(): array
    {
        return Drill::query()
            ->orderByRaw('COALESCE(held_at, scheduled_on) desc')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Drill $drill) => [
                'id' => $drill->id,
                'type' => $drill->type,
                'scheduled_on' => $drill->scheduled_on?->toDateString(),
                'held_at' => $drill->held_at?->toDateTimeString(),
                'duration_minutes' => $drill->duration_minutes,
                'participants' => $drill->participants,
                'findings' => $drill->findings,
                'scheduled' => $drill->held_at === null,
            ])->all();
    }

    /**
     * Recording a drill writes it into the school calendar too, so the drill
     * schedule lives in calendar_periods with the other dated commitments.
     */
    public function recordDrill(array $data, User $actor): Drill
    {
        return DB::transaction(function () use ($data, $actor) {
            $date = $data['scheduled_on'] ?? $data['held_at'] ?? null;
            $periodId = $date ? $this->calendarPeriod($data['type'], $date) : null;

            $drill = Drill::create($data + [
                'calendar_period_id' => $periodId,
                'recorded_by' => $actor->id,
            ]);

            activity('safety')
                ->performedOn($drill)
                ->withProperties([
                    'type' => $drill->type,
                    'held' => $drill->held_at !== null,
                    'has_findings' => filled($drill->findings),
                ])
                ->log('drill.recorded');

            return $drill;
        });
    }

    private function calendarPeriod(string $type, string $date): ?int
    {
        $yearId = AcademicYear::query()->where('is_current', true)->value('id')
            ?? AcademicYear::query()->orderByDesc('start_date')->value('id');

        if (! $yearId) {
            return null;
        }

        return DB::table('calendar_periods')->insertGetId([
            'academic_year_id' => $yearId,
            'type' => 'drill',
            'title' => 'Exercice de sécurité — '.$this->typeLabel($type),
            'start_date' => substr($date, 0, 10),
            'end_date' => substr($date, 0, 10),
            'created_at' => now(),
        ]);
    }

    public function typeLabel(?string $type): string
    {
        return self::TYPE_LABELS[$type] ?? (string) $type;
    }

    /** The front desk log: open visits first, then the history. */
    public function visitors(?string $status = null): array
    {
        return Visitor::query()
            ->with('host:id,first_name,last_name')
            ->when($status === 'open', fn ($query) => $query->whereNull('checked_out_at'))
            ->orderByRaw('checked_out_at IS NOT NULL')
            ->orderByDesc('checked_in_at')
            ->limit(200)
            ->get()
            ->map(fn (Visitor $visitor) => [
                'id' => $visitor->id,
                'name' => $visitor->name,
                'organisation' => $visitor->organisation,
                'purpose' => $visitor->purpose,
                'phone' => $visitor->phone,
                'badge_number' => $visitor->badge_number,
                'host' => $visitor->host?->full_name,
                'checked_in_at' => $visitor->checked_in_at?->toDateTimeString(),
                'checked_out_at' => $visitor->checked_out_at?->toDateTimeString(),
                'open' => $visitor->checked_out_at === null,
            ])->all();
    }

    public function signIn(array $data, User $actor): Visitor
    {
        $visitor = Visitor::create($data + [
            'checked_in_at' => $data['checked_in_at'] ?? now(),
            'signed_in_by' => $actor->id,
        ]);

        activity('safety')
            ->performedOn($visitor)
            ->withProperties(['host_staff_id' => $visitor->host_staff_id])
            ->log('visitor.signed_in');

        return $visitor;
    }

    /** One open entry per visit, closed exactly once at the desk. */
    public function signOut(Visitor $visitor, User $actor): Visitor
    {
        if ($visitor->checked_out_at !== null) {
            throw ValidationException::withMessages([
                'visitor' => 'Cette visite est déjà clôturée.',
            ]);
        }

        $visitor->forceFill(['checked_out_at' => now()])->save();

        activity('safety')
            ->performedOn($visitor)
            ->withProperties(['minutes' => $visitor->checked_in_at?->diffInMinutes($visitor->checked_out_at)])
            ->log('visitor.signed_out');

        return $visitor;
    }

    public function incidents(User $viewer): array
    {
        $detailed = (bool) $viewer->can('safety.safeguarding');

        return SafetyIncident::query()
            ->with('reportedBy:id,name')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (SafetyIncident $incident) => $this->incidentPayload($incident, $detailed))
            ->all();
    }

    /** The detail is withheld from a plain safety.view holder. */
    public function incidentPayload(SafetyIncident $incident, bool $detailed): array
    {
        return [
            'id' => $incident->id,
            'type' => $incident->type,
            'severity' => $incident->severity,
            'occurred_at' => $incident->occurred_at?->toDateTimeString(),
            'status' => $incident->status,
            'reported_by' => $incident->reportedBy?->name,
            'detail' => $detailed,
            ...($detailed ? [
                'description' => $incident->description,
                'authority_notified_at' => $incident->authority_notified_at?->toDateTimeString(),
                'actions_taken' => $incident->actions_taken,
            ] : []),
        ];
    }

    public function storeIncident(array $data, User $actor): SafetyIncident
    {
        $incident = SafetyIncident::create($data + [
            'reported_by_user_id' => $actor->id,
            'status' => $data['status'] ?? 'open',
        ]);

        activity('safety')
            ->performedOn($incident)
            ->withProperties([
                'type' => $incident->type,
                'severity' => $incident->severity,
                'fields' => array_keys($data),
                'has_description' => filled($incident->description),
            ])
            ->log('safety_incident.reported');

        return $incident;
    }

    public function checks(): array
    {
        $today = today()->startOfDay();

        return SafeguardingCheck::query()
            ->with('staff:id,first_name,last_name')
            ->orderByDesc('checked_on')
            ->orderByDesc('id')
            ->get()
            ->map(fn (SafeguardingCheck $check) => [
                'id' => $check->id,
                'staff_id' => $check->staff_id,
                'staff_name' => $check->staff?->full_name,
                'type' => $check->type,
                'checked_on' => $check->checked_on?->toDateString(),
                'expires_on' => $check->expires_on?->toDateString(),
                'notes' => $check->notes,
                'expired' => $check->expires_on !== null && $check->expires_on->lt($today),
                'expiring_soon' => $check->expires_on !== null
                    && $check->expires_on->gte($today)
                    && $check->expires_on->lte($today->copy()->addDays(30)),
            ])->all();
    }

    public function storeCheck(array $data, User $actor): SafeguardingCheck
    {
        $check = SafeguardingCheck::create($data + ['recorded_by' => $actor->id]);

        activity('safety')
            ->performedOn($check)
            ->withProperties([
                'staff_id' => $check->staff_id,
                'type' => $check->type,
                'expires_on' => $check->expires_on?->toDateString(),
            ])
            ->log('safeguarding_check.recorded');

        return $check;
    }

    /**
     * Per-staff state of the mandatory checks, for the staff list badge and the
     * warning shown before a login is issued.
     */
    public function staffSummary(array $staffIds): array
    {
        $checks = SafeguardingCheck::query()
            ->whereIn('staff_id', $staffIds)
            ->get(['staff_id', 'type', 'expires_on']);

        $today = today()->startOfDay();

        $summary = [];
        foreach ($staffIds as $id) {
            $summary[$id] = ['missing' => [], 'expired' => [], 'ok' => true];
        }

        foreach ($checks as $check) {
            if (! isset($summary[$check->staff_id])) {
                continue;
            }

            $expired = $check->expires_on !== null && $check->expires_on->lt($today);

            if ($expired) {
                $summary[$check->staff_id]['expired'][] = $check->type;
            }
        }

        foreach ($summary as $id => $state) {
            foreach (SafeguardingCheck::MANDATORY as $type) {
                $onFile = $checks->where('staff_id', $id)->where('type', $type);

                if ($onFile->isEmpty()) {
                    $summary[$id]['missing'][] = $type;
                }
            }

            $summary[$id]['missing'] = array_values(array_unique($summary[$id]['missing']));
            $summary[$id]['expired'] = array_values(array_unique($summary[$id]['expired']));
            $summary[$id]['ok'] = $summary[$id]['missing'] === [] && $summary[$id]['expired'] === [];
        }

        return $summary;
    }
}
