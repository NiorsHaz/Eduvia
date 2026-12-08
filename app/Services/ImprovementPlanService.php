<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\DisciplineIncident;
use App\Models\Expense;
use App\Models\GoalProgress;
use App\Models\GradingPolicy;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\StrategicGoal;
use App\Models\StrategicPlan;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermResult;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Area 3: vision, mission and strategy. A goal is never a typed number kept by
 * hand — each metric resolves to a query over data the school already records,
 * so a board pack cannot drift from the register.
 */
class ImprovementPlanService
{
    public const METRICS = [
        'attendance_rate' => ['label' => 'Taux de présence', 'unit' => '%', 'direction' => 'up'],
        'pass_rate' => ['label' => 'Taux de réussite', 'unit' => '%', 'direction' => 'up'],
        'graduation_rate' => ['label' => 'Taux de promotion', 'unit' => '%', 'direction' => 'up'],
        'discipline_rate' => ['label' => 'Incidents disciplinaires pour 100 élèves', 'unit' => '', 'direction' => 'down'],
        'budget_variance' => ['label' => 'Écart recettes / dépenses', 'unit' => '%', 'direction' => 'up'],
    ];

    public function plans(): array
    {
        return StrategicPlan::query()
            ->withCount('goals')
            ->orderByDesc('period_start')
            ->orderBy('name')
            ->orderByDesc('version')
            ->get()
            ->map(fn (StrategicPlan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'version' => $plan->version,
                'status' => $plan->status,
                'period_start' => $plan->period_start?->toDateString(),
                'period_end' => $plan->period_end?->toDateString(),
                'goals_count' => (int) $plan->goals_count,
            ])->all();
    }

    public function planPayload(StrategicPlan $plan): array
    {
        $plan->loadMissing(['goals.owner:id,first_name,last_name', 'goals.progress', 'supersedes:id,name,version']);

        $goals = $plan->goals
            ->map(fn (StrategicGoal $goal) => $this->goalPayload($goal))
            ->values();

        return [
            'id' => $plan->id,
            'name' => $plan->name,
            'version' => $plan->version,
            'status' => $plan->status,
            'period_start' => $plan->period_start?->toDateString(),
            'period_end' => $plan->period_end?->toDateString(),
            'mission' => $plan->mission,
            'vision' => $plan->vision,
            'values' => $plan->values ?? [],
            'approved_on' => $plan->approved_on?->toDateString(),
            'board_approval_document_id' => $plan->board_approval_document_id,
            'supersedes_id' => $plan->supersedes_id,
            'supersedes' => $plan->supersedes ? [
                'id' => $plan->supersedes->id,
                'version' => $plan->supersedes->version,
            ] : null,
            'editable' => $plan->isDraft(),
            'goals_count' => $goals->count(),
            'goals' => $goals->all(),
        ];
    }

    public function currentPeriod(): string
    {
        $term = Term::query()->where('data_entry_open', true)->orderByDesc('start_date')->first()
            ?? Term::query()->orderByDesc('start_date')->first();

        return $term ? $term->start_date->format('Y').'-T'.$term->sequence : now()->format('Y').'-Q'.ceil(now()->month / 3);
    }

    public function createPlan(array $data, User $actor): StrategicPlan
    {
        // A name identifies the plan line; versions of it share the name.
        $next = (int) StrategicPlan::query()->where('name', $data['name'])->max('version') + 1;

        $plan = StrategicPlan::create($data + [
            'version' => $next,
            'status' => 'draft',
            'created_by' => $actor->id,
        ]);

        activity('strategy')
            ->performedOn($plan)
            ->withProperties(['name' => $plan->name, 'version' => $plan->version])
            ->log('strategic_plan.created');

        return $plan;
    }

    public function updatePlan(StrategicPlan $plan, array $data, User $actor): StrategicPlan
    {
        $this->assertDraft($plan);

        $plan->fill($data)->save();

        activity('strategy')
            ->performedOn($plan)
            ->withProperties(['fields' => array_keys($data)])
            ->log('strategic_plan.updated');

        return $plan;
    }

    /** Approval is the moment the plan stops being editable in place. */
    public function approve(StrategicPlan $plan, array $data, User $actor): StrategicPlan
    {
        if ($plan->status === 'approved') {
            throw ValidationException::withMessages(['status' => 'Ce plan est déjà approuvé.']);
        }

        if ($plan->goals()->count() === 0) {
            throw ValidationException::withMessages([
                'goals' => 'Un plan doit avoir au moins un objectif mesurable avant approbation.',
            ]);
        }

        $plan->forceFill([
            'status' => 'approved',
            'approved_on' => $data['approved_on'] ?? today()->toDateString(),
            'board_approval_document_id' => $data['board_approval_document_id'] ?? $plan->board_approval_document_id,
        ])->save();

        activity('strategy')
            ->performedOn($plan)
            ->withProperties([
                'version' => $plan->version,
                'approved_on' => $plan->approved_on?->toDateString(),
                'has_board_document' => $plan->board_approval_document_id !== null,
            ])
            ->log('strategic_plan.approved');

        return $plan;
    }

    /** The only way to change an approved plan: a new draft version keeping its goals. */
    public function newVersion(StrategicPlan $plan, User $actor): StrategicPlan
    {
        if ($plan->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Un brouillon se modifie directement, sans nouvelle version.',
            ]);
        }

        return DB::transaction(function () use ($plan, $actor) {
            $next = (int) StrategicPlan::query()->where('name', $plan->name)->max('version') + 1;

            $copy = StrategicPlan::create([
                'name' => $plan->name,
                'version' => $next,
                'period_start' => $plan->period_start,
                'period_end' => $plan->period_end,
                'mission' => $plan->mission,
                'vision' => $plan->vision,
                'values' => $plan->values,
                'status' => 'draft',
                'supersedes_id' => $plan->id,
                'created_by' => $actor->id,
            ]);

            foreach ($plan->goals as $goal) {
                $copy->goals()->create([
                    'title' => $goal->title,
                    'metric' => $goal->metric,
                    'direction' => $goal->direction,
                    'baseline' => $goal->baseline,
                    'target' => $goal->target,
                    'owner_staff_id' => $goal->owner_staff_id,
                    'due_on' => $goal->due_on,
                ]);
            }

            activity('strategy')
                ->performedOn($copy)
                ->withProperties(['from_plan_id' => $plan->id, 'version' => $copy->version])
                ->log('strategic_plan.versioned');

            return $copy;
        });
    }

    public function addGoal(StrategicPlan $plan, array $data, User $actor): StrategicGoal
    {
        $this->assertDraft($plan);

        $goal = $plan->goals()->create($data + [
            'direction' => self::METRICS[$data['metric']]['direction'] ?? 'up',
        ]);

        activity('strategy')
            ->performedOn($plan)
            ->withProperties(['goal_id' => $goal->id, 'metric' => $goal->metric, 'target' => (float) $goal->target])
            ->log('strategic_goal.created');

        return $goal;
    }

    public function updateGoal(StrategicGoal $goal, array $data, User $actor): StrategicGoal
    {
        $this->assertDraft($goal->plan);

        if (isset($data['metric'])) {
            $data['direction'] = self::METRICS[$data['metric']]['direction'] ?? $goal->direction;
        }

        $goal->fill($data)->save();

        activity('strategy')
            ->performedOn($goal->plan)
            ->withProperties(['goal_id' => $goal->id, 'fields' => array_keys($data)])
            ->log('strategic_goal.updated');

        return $goal;
    }

    /**
     * Progress keeps being recorded after approval — that is the measurement the
     * board asks for. One row per goal and period, so a re-entry corrects itself
     * instead of duplicating the quarter.
     */
    public function recordProgress(StrategicGoal $goal, array $data, User $actor): GoalProgress
    {
        $progress = GoalProgress::updateOrCreate(
            ['strategic_goal_id' => $goal->id, 'period' => $data['period']],
            [
                'term_id' => $data['term_id'] ?? null,
                'value' => $data['value'],
                'note' => $data['note'] ?? null,
                'recorded_on' => $data['recorded_on'] ?? today()->toDateString(),
                'recorded_by' => $actor->id,
            ]
        );

        activity('strategy')
            ->performedOn($goal->plan)
            ->withProperties([
                'goal_id' => $goal->id,
                'period' => $progress->period,
                'value' => (float) $progress->value,
            ])
            ->log('goal_progress.recorded');

        return $progress;
    }

    public function goalPayload(StrategicGoal $goal): array
    {
        $goal->loadMissing(['progress', 'owner:id,first_name,last_name']);

        $latest = $goal->progress
            ->sortBy([['recorded_on', 'desc'], ['id', 'desc']])
            ->first();

        $computed = $latest ? null : $this->metricValue($goal->metric)['value'];
        $current = $latest ? (float) $latest->value : $computed;
        $percent = $this->percent($goal, $current);

        return [
            'id' => $goal->id,
            'title' => $goal->title,
            'metric' => $goal->metric,
            'metric_label' => self::METRICS[$goal->metric]['label'] ?? $goal->metric,
            'unit' => self::METRICS[$goal->metric]['unit'] ?? '',
            'direction' => $goal->direction,
            'baseline' => $goal->baseline !== null ? (float) $goal->baseline : null,
            'target' => $goal->target !== null ? (float) $goal->target : null,
            'current' => $current,
            'current_source' => $latest ? 'recorded' : 'computed',
            'percent' => $percent,
            'status' => $this->statusFor($percent, $current !== null),
            'owner_staff_id' => $goal->owner_staff_id,
            'owner' => trim(($goal->owner?->first_name ?? '').' '.($goal->owner?->last_name ?? '')) ?: null,
            'due_on' => $goal->due_on?->toDateString(),
            'progress' => $goal->progress->map(fn (GoalProgress $entry) => [
                'id' => $entry->id,
                'period' => $entry->period,
                'value' => (float) $entry->value,
                'note' => $entry->note,
                'recorded_on' => $entry->recorded_on?->toDateString(),
            ])->values()->all(),
        ];
    }

    /** The quarterly review: each goal at the period asked for, plus the year-to-date summary. */
    public function review(StrategicPlan $plan, ?string $period = null): array
    {
        $period = $period ?: $this->currentPeriod();

        $plan->load(['goals.progress', 'goals.owner:id,first_name,last_name']);

        $rows = $plan->goals->map(function (StrategicGoal $goal) use ($period) {
            $entry = $goal->progress->firstWhere('period', $period);
            $value = $entry ? (float) $entry->value : $this->metricValue($goal->metric)['value'];
            $percent = $this->percent($goal, $value);

            return [
                'goal_id' => $goal->id,
                'title' => $goal->title,
                'metric' => $goal->metric,
                'metric_label' => self::METRICS[$goal->metric]['label'] ?? $goal->metric,
                'unit' => self::METRICS[$goal->metric]['unit'] ?? '',
                'baseline' => $goal->baseline !== null ? (float) $goal->baseline : null,
                'target' => $goal->target !== null ? (float) $goal->target : null,
                'value' => $value,
                'recorded' => $entry !== null,
                'note' => $entry?->note,
                'percent' => $percent,
                'status' => $this->statusFor($percent, $value !== null),
                'owner' => trim(($goal->owner?->first_name ?? '').' '.($goal->owner?->last_name ?? '')) ?: null,
            ];
        })->values();

        return [
            'plan_id' => $plan->id,
            'plan' => $plan->name,
            'version' => $plan->version,
            'period' => $period,
            'goals' => $rows->all(),
            'summary' => $rows->countBy('status')->all(),
        ];
    }

    public function metrics(?int $termId = null): array
    {
        return collect(self::METRICS)
            ->map(fn (array $definition, string $key) => [
                'key' => $key,
                'label' => $definition['label'],
                'unit' => $definition['unit'],
                'direction' => $definition['direction'],
                ...$this->metricValue($key, $termId),
            ])
            ->values()
            ->all();
    }

    /** Every metric is a query, never a figure typed into a screen. */
    public function metricValue(string $metric, ?int $termId = null): array
    {
        return match ($metric) {
            'attendance_rate' => $this->attendanceRate($termId),
            'pass_rate' => $this->passRate($termId),
            'graduation_rate' => $this->graduationRate(),
            'discipline_rate' => $this->disciplineRate($termId),
            'budget_variance' => $this->budgetVariance(),
            default => throw ValidationException::withMessages(['metric' => 'Indicateur inconnu.']),
        };
    }

    private function attendanceRate(?int $termId): array
    {
        $tenantId = app(TenantContext::class)->id();

        $row = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.session_id')
            ->where('r.school_id', $tenantId)
            ->where('s.school_id', $tenantId)
            ->when($termId, fn ($query) => $query->where('s.term_id', $termId))
            ->selectRaw("COUNT(*) as marked, SUM(CASE WHEN r.status IN ('present', 'late') THEN 1 ELSE 0 END) as attended")
            ->first();

        $marked = (int) ($row->marked ?? 0);

        return [
            'value' => $marked > 0 ? round((int) $row->attended / $marked * 100, 1) : null,
            'sample' => $marked,
        ];
    }

    private function passRate(?int $termId): array
    {
        $termId = $termId ?: $this->currentTermId();
        $passMark = (float) (GradingPolicy::query()->where('is_active', true)->value('pass_mark') ?? 10);

        $base = fn () => TermResult::query()
            ->whereNotNull('average')
            ->when($termId, fn ($query) => $query->where('term_id', $termId));

        $total = $base()->count();
        $passed = $base()->where('average', '>=', $passMark)->count();

        return [
            'value' => $total > 0 ? round($passed / $total * 100, 1) : null,
            'sample' => $total,
        ];
    }

    private function graduationRate(): array
    {
        $row = DB::table('annual_results')
            ->where('school_id', app(TenantContext::class)->id())
            ->whereIn('decision', ['promoted', 'repeat', 'council_review'])
            ->selectRaw("COUNT(*) as decided, SUM(CASE WHEN decision = 'promoted' THEN 1 ELSE 0 END) as promoted")
            ->first();

        $decided = (int) ($row->decided ?? 0);

        return [
            'value' => $decided > 0 ? round((int) $row->promoted / $decided * 100, 1) : null,
            'sample' => $decided,
        ];
    }

    private function disciplineRate(?int $termId): array
    {
        $students = Student::query()->where('status', 'enrolled')->count();

        if ($students === 0) {
            return ['value' => null, 'sample' => 0];
        }

        $incidents = DisciplineIncident::query()
            ->when($termId, fn ($query) => $query->where('term_id', $termId))
            ->count();

        return [
            'value' => round($incidents / $students * 100, 1),
            'sample' => $students,
        ];
    }

    /**
     * No budget table exists, so the variance is read as income actually collected
     * against expenses approved or paid — the figure a finance committee tracks.
     */
    private function budgetVariance(): array
    {
        $yearId = AcademicYear::query()->where('is_current', true)->value('id');

        if (! $yearId) {
            return ['value' => null, 'sample' => 0];
        }

        $income = (int) Payment::query()
            ->where('academic_year_id', $yearId)
            ->where('status', 'verified')
            ->sum('amount');

        if ($income === 0) {
            return ['value' => null, 'sample' => 0];
        }

        $expenses = (int) Expense::query()
            ->where('academic_year_id', $yearId)
            ->whereIn('status', ['approved', 'paid'])
            ->sum('amount');

        return [
            'value' => round(($income - $expenses) / $income * 100, 1),
            'sample' => $income,
        ];
    }

    public function percent(StrategicGoal $goal, ?float $value): ?float
    {
        if ($value === null || $goal->target === null) {
            return null;
        }

        $baseline = (float) ($goal->baseline ?? 0);
        $target = (float) $goal->target;
        $span = $target - $baseline;

        if (abs($span) < 0.0001) {
            return $value >= $target ? 100.0 : 0.0;
        }

        return round(max(0, min(100, ($value - $baseline) / $span * 100)), 1);
    }

    private function statusFor(?float $percent, bool $hasValue): string
    {
        if (! $hasValue || $percent === null) {
            return 'no_data';
        }

        return match (true) {
            $percent >= 100 => 'achieved',
            $percent >= 66 => 'on_track',
            $percent >= 33 => 'at_risk',
            default => 'off_track',
        };
    }

    private function assertDraft(StrategicPlan $plan): void
    {
        if (! $plan->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Un plan approuvé ne se modifie pas : créez une nouvelle version.',
            ]);
        }
    }

    public function currentTermId(): ?int
    {
        return Term::query()->where('data_entry_open', true)->value('id')
            ?? Term::query()->orderByDesc('start_date')->value('id');
    }

    public function owners(): Collection
    {
        return Staff::query()
            ->whereNull('deleted_at')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name'])
            ->map(fn (Staff $staff) => [
                'id' => $staff->id,
                'name' => trim($staff->first_name.' '.$staff->last_name),
            ]);
    }
}
