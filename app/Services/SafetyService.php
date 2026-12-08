<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Drill;
use App\Models\EmergencyPlan;
use App\Models\SafeguardingCheck;
use App\Models\SafetyIncident;
use App\Models\User;
use App\Models\Visitor;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantNotResolved;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Area 9: plans and drills, the visitor log, safety incidents and the
 * safeguarding file. Incident detail is safeguarding material, so the payload
 * withholds it unless the reader holds safety.safeguarding.
 */
class SafetyService
{
    private const DRILL_LABELS = [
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
                'overdue_review' => $plan->reviewed_on === null || $plan->reviewed_on->lt(today()->subMonths(12)),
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
            ->map(fn (Drill $drill) => $this->drillPayload($drill))
            ->all();
    }

    public function drillPayload(Drill $drill): array
    {
        return [
            'id' => $drill->id,
            'type' => $drill->type,
            'scheduled_on' => $drill->scheduled_on?->toDateString(),
            'held_at' => $drill->held_at?->toDateTimeString(),
            'duration_minutes' => $drill->duration_minutes,
            'participants' => $drill->participants,
            'findings' => $drill->findings,
            'scheduled' => $drill->held_at === null,
        ];
    }

    /**
     * A drill enters the register either as a scheduled exercise or as one
     * already held and written up. A future date is always a schedule, never a
     * held drill, and the findings only become mandatory once it has been held.
     */
    public function recordDrill(array $data, User $actor): Drill
    {
        if (filled($data['held_at'] ?? null) && Carbon::parse($data['held_at'])->isFuture()) {
            $data['scheduled_on'] = $data['scheduled_on'] ?? Carbon::parse($data['held_at'])->toDateString();
            $data['held_at'] = null;
        }

        if (blank($data['scheduled_on'] ?? null) && blank($data['held_at'] ?? null)) {
            throw ValidationException::withMessages([
                'scheduled_on' => 'Indiquez la date de l’exercice ou celle à laquelle il est programmé.',
            ]);
        }

        if (filled($data['held_at'] ?? null) && blank($data['findings'] ?? null)) {
            throw ValidationException::withMessages([
                'findings' => 'Un exercice réalisé doit être accompagné de ses enseignements.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor) {
            $drill = Drill::create($data + [
                'calendar_period_id' => $this->calendarPeriod($data['scheduled_on'] ?? $data['held_at'] ?? null, $data['type']),
                'recorded_by' => $actor->id,
            ]);

            $this->auditDrill($drill, 'drill.recorded');

            return $drill;
        });
    }

    /** Completing a scheduled drill: from here on it needs its findings. */
    public function markHeld(Drill $drill, array $data, User $actor): Drill
    {
        if ($drill->held_at !== null) {
            throw ValidationException::withMessages([
                'drill' => 'Cet exercice est déjà enregistré comme réalisé.',
            ]);
        }

        $drill->fill($data + ['held_at' => now()])->save();

        $this->auditDrill($drill, 'drill.held');

        return $drill;
    }

    private function auditDrill(Drill $drill, string $event): void
    {
        activity('safety')
            ->performedOn($drill)
            ->withProperties([
                'type' => $drill->type,
                'held' => $drill->held_at !== null,
                'has_findings' => filled($drill->findings),
            ])
            ->log($event);
    }

    private function calendarPeriod(?string $date, string $type): ?int
    {
        if (! $date) {
            return null;
        }

        $yearId = AcademicYear::query()->where('is_current', true)->value('id')
            ?? AcademicYear::query()->orderByDesc('start_date')->value('id');

        if (! $yearId) {
            return null;
        }

        return DB::table('calendar_periods')->insertGetId([
            'school_id' => app(TenantContext::class)->id() ?? throw new TenantNotResolved('No tenant context.'),
            'academic_year_id' => $yearId,
            'type' => 'drill',
            'title' => 'Exercice de sécurité — '.(self::DRILL_LABELS[$type] ?? $type),
            'start_date' => substr($date, 0, 10),
            'end_date' => substr($date, 0, 10),
            'created_at' => now(),
        ]);
    }

    /** The front desk log: open visits first, then the history. */
    public function visitors(): array
    {
        return Visitor::query()
            ->with('host:id,first_name,last_name')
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
        $today = today();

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

        $summary = [];

        foreach ($staffIds as $id) {
            $missing = [];
            $expired = [];

            foreach (SafeguardingCheck::MANDATORY as $type) {
                $onFile = $checks->where('staff_id', $id)->where('type', $type);

                if ($onFile->isEmpty()) {
                    $missing[] = $type;
                } elseif ($onFile->every(fn ($check) => $check->expires_on !== null && $check->expires_on->lt(today()))) {
                    $expired[] = $type;
                }
            }

            $summary[$id] = ['missing' => $missing, 'expired' => $expired, 'ok' => $missing === [] && $expired === []];
        }

        return $summary;
    }
}
