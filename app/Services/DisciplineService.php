<?php

namespace App\Services;

use App\Models\DisciplineAction;
use App\Models\DisciplineAppeal;
use App\Models\DisciplineCategory;
use App\Models\DisciplineIncident;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DisciplineService
{
    public const INCIDENT_STATUSES = ['open', 'under_review', 'decided', 'appealed', 'closed'];

    public function createIncident(array $data, User $actor): DisciplineIncident
    {
        $incident = DisciplineIncident::create($data + [
            'status' => $data['status'] ?? 'open',
            'created_by' => $actor->id,
        ]);

        activity('discipline')
            ->performedOn($incident)
            ->withProperties([
                'student_id' => $incident->student_id,
                'category_id' => $incident->discipline_category_id,
                'occurred_at' => $incident->occurred_at?->toDateTimeString(),
            ])
            ->log('discipline_incident.created');

        return $incident;
    }

    public function updateIncident(DisciplineIncident $incident, array $data, User $actor): DisciplineIncident
    {
        $incident->fill($data)->save();

        activity('discipline')
            ->performedOn($incident)
            ->withProperties(['fields' => array_keys($data), 'status' => $incident->status])
            ->log('discipline_incident.updated');

        return $incident;
    }

    /**
     * The guide's due process, enforced in one place: a suspension or expulsion
     * needs the family notified and heard first, and an expulsion needs a second
     * approver who is not the person deciding.
     */
    public function recordAction(DisciplineIncident $incident, array $data, User $actor): DisciplineAction
    {
        $type = $data['type'];

        if (in_array($type, DisciplineAction::DUE_PROCESS_TYPES, true)) {
            $missing = [];

            if (empty($data['notice_sent_at'])) {
                $missing['notice_sent_at'] = 'A suspension or expulsion needs the date the family was notified.';
            }

            if (empty($data['response_at'])) {
                $missing['response_at'] = 'A suspension or expulsion needs the date the family responded.';
            }

            if ($missing !== []) {
                throw ValidationException::withMessages($missing);
            }
        }

        if ($type === 'expulsion') {
            $second = $data['second_approver_id'] ?? null;

            if (! $second) {
                throw ValidationException::withMessages([
                    'second_approver_id' => 'An expulsion needs a second approver.',
                ]);
            }

            if ((int) $second === (int) $actor->id) {
                throw ValidationException::withMessages([
                    'second_approver_id' => 'The second approver must be someone other than the person deciding.',
                ]);
            }
        }

        // A category may restrict which consequences the rules allow for it.
        $allowed = $incident->category?->allowed_consequences ?? [];
        if ($allowed !== [] && ! in_array($type, $allowed, true)) {
            throw ValidationException::withMessages([
                'type' => 'The rules do not allow this consequence for that category.',
            ]);
        }

        $isExpulsion = $type === 'expulsion';

        $action = $incident->actions()->create($data + [
            'decided_by' => $actor->id,
            'decided_at' => now(),
            'second_approved_at' => $isExpulsion ? now() : null,
        ]);

        if (in_array($incident->status, ['open', 'under_review'], true)) {
            $incident->update(['status' => 'decided']);
        }

        activity('discipline')
            ->performedOn($incident)
            ->withProperties([
                'action_id' => $action->id,
                'type' => $action->type,
                'notice_sent' => $action->notice_sent_at !== null,
                'second_approver_id' => $action->second_approver_id,
            ])
            ->log('discipline_action.decided');

        return $action;
    }

    public function lodgeAppeal(DisciplineAction $action, array $data, User $actor): DisciplineAppeal
    {
        $appeal = $action->appeals()->create($data + [
            'lodged_at' => $data['lodged_at'] ?? today()->toDateString(),
        ]);

        $action->incident->update(['status' => 'appealed']);

        activity('discipline')
            ->performedOn($action->incident)
            ->withProperties(['appeal_id' => $appeal->id, 'action_id' => $action->id])
            ->log('discipline_appeal.lodged');

        return $appeal;
    }

    /** An appeal is only closed with its outcome written down. */
    public function closeAppeal(DisciplineAppeal $appeal, array $data, User $actor): DisciplineAppeal
    {
        $appeal->forceFill([
            'outcome' => $data['outcome'],
            'decided_by' => $actor->id,
            'decided_at' => now(),
        ])->save();

        $appeal->action->incident->update(['status' => 'closed']);

        activity('discipline')
            ->performedOn($appeal)
            ->withProperties(['action_id' => $appeal->discipline_action_id])
            ->log('discipline_appeal.decided');

        return $appeal;
    }

    /**
     * The register: one row per incident with the names a screen needs. Shared by
     * the screen and the CSV export so both always agree.
     */
    public function register(Request $request, int $perPage = 50)
    {
        $query = DisciplineIncident::query()
            ->with([
                'student:id,first_name,last_name,student_number',
                'category:id,name,severity',
                'reportedBy:id,first_name,last_name',
            ])
            ->withCount('actions')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('discipline_category_id', $request->integer('category_id')))
            ->when($request->filled('term_id'), fn ($q) => $q->where('term_id', $request->integer('term_id')))
            ->when($request->filled('class_id'), fn ($q) => $q->whereHas(
                'student.currentEnrollment',
                fn ($w) => $w->where('class_id', $request->integer('class_id'))
            ))
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->integer('student_id')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->whereHas('student', fn ($w) => $w->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('student_number', 'like', $term));
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

        if ($perPage <= 0) {
            return $query->get();
        }

        return $query->paginate($perPage);
    }

    public function summary(array $filters = []): array
    {
        $rows = $this->register(new Request($filters), 0);

        return $rows->map(fn (DisciplineIncident $incident) => $this->payload($incident))->all();
    }

    public function payload(DisciplineIncident $incident): array
    {
        return [
            'id' => $incident->id,
            'student_id' => $incident->student_id,
            'student_name' => trim(($incident->student?->first_name ?? '').' '.($incident->student?->last_name ?? '')),
            'student_number' => $incident->student?->student_number,
            'category_id' => $incident->discipline_category_id,
            'category' => $incident->category?->name,
            'severity' => $incident->category?->severity,
            'occurred_at' => $incident->occurred_at?->toDateTimeString(),
            'location' => $incident->location,
            'description' => $incident->description,
            'witnesses' => $incident->witnesses,
            'status' => $incident->status,
            'reported_by' => trim(($incident->reportedBy?->first_name ?? '').' '.($incident->reportedBy?->last_name ?? '')) ?: null,
            'actions_count' => (int) ($incident->actions_count ?? $incident->actions()->count()),
            'term_id' => $incident->term_id,
        ];
    }

    /**
     * Early warning from §5.3: ten percent unexcused absence in a term is a case
     * waiting to happen, not a figure to accumulate quietly.
     */
    public function watchlist(?int $termId = null, int $threshold = 10): array
    {
        $termId = $termId ?: $this->currentTermId();

        $rows = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.session_id')
            ->when($termId, fn ($q) => $q->where('s.term_id', $termId))
            ->groupBy('r.student_id')
            ->selectRaw("r.student_id, COUNT(*) as marked, SUM(CASE WHEN r.status = 'absent' THEN 1 ELSE 0 END) as unexcused")
            ->get();

        $students = Student::query()
            ->whereIn('id', $rows->pluck('student_id'))
            ->get(['id', 'first_name', 'last_name', 'student_number'])
            ->keyBy('id');

        $openCases = DisciplineIncident::query()
            ->whereIn('student_id', $rows->pluck('student_id'))
            ->whereIn('status', ['open', 'under_review', 'appealed'])
            ->selectRaw('student_id, count(*) as total')
            ->groupBy('student_id')
            ->pluck('total', 'student_id');

        $items = $rows
            ->map(function ($row) use ($students, $openCases, $threshold) {
                $marked = (int) $row->marked;
                $unexcused = (int) $row->unexcused;
                $rate = $marked > 0 ? round($unexcused / $marked * 100, 1) : 0.0;
                $student = $students->get($row->student_id);

                return [
                    'student_id' => (int) $row->student_id,
                    'student_name' => trim(($student?->first_name ?? '').' '.($student?->last_name ?? '')),
                    'student_number' => $student?->student_number,
                    'marked' => $marked,
                    'unexcused' => $unexcused,
                    'rate' => $rate,
                    'suggested' => $rate >= $threshold,
                    'open_cases' => (int) ($openCases[$row->student_id] ?? 0),
                ];
            })
            ->filter(fn ($row) => $row['suggested'])
            ->sortByDesc('rate')
            ->values();

        return [
            'term_id' => $termId,
            'threshold' => $threshold,
            'count' => $items->count(),
            'items' => $items,
        ];
    }

    /** Counting endpoint for reporting: by category and by class group. */
    public function stats(?int $termId = null): array
    {
        $termId = $termId ?: $this->currentTermId();

        $base = fn () => DB::table('discipline_incidents as i')
            ->when($termId, fn ($q) => $q->where('i.term_id', $termId));

        $byCategory = $base()
            ->join('discipline_categories as c', 'c.id', '=', 'i.discipline_category_id')
            ->selectRaw('c.id, c.name, c.severity, count(*) as total')
            ->groupBy('c.id', 'c.name', 'c.severity')
            ->orderByDesc('total')
            ->get();

        $byStatus = $base()
            ->selectRaw('i.status, count(*) as total')
            ->groupBy('i.status')
            ->pluck('total', 'status');

        $byClass = $base()
            ->join('enrollments as e', 'e.student_id', '=', 'i.student_id')
            ->join('classes as cl', 'cl.id', '=', 'e.class_id')
            ->whereNull('e.end_date')
            ->selectRaw('cl.id, cl.name, count(*) as total')
            ->groupBy('cl.id', 'cl.name')
            ->orderByDesc('total')
            ->get();

        $consequences = DB::table('discipline_actions as a')
            ->join('discipline_incidents as i', 'i.id', '=', 'a.discipline_incident_id')
            ->when($termId, fn ($q) => $q->where('i.term_id', $termId))
            ->selectRaw('a.type, count(*) as total')
            ->groupBy('a.type')
            ->pluck('total', 'type');

        return [
            'term_id' => $termId,
            'total' => (int) $byCategory->sum('total'),
            'by_category' => $byCategory,
            'by_status' => $byStatus,
            'by_class' => $byClass,
            'consequences' => $consequences,
        ];
    }

    public function summaryCounts(): array
    {
        return [
            'open_incidents' => DisciplineIncident::whereIn('status', ['open', 'under_review'])->count(),
            'appeals_open' => DisciplineIncident::where('status', 'appealed')->count(),
            'suspensions_active' => DisciplineAction::where('type', 'suspension')
                ->whereDate('ends_on', '>=', today())
                ->count(),
            'monitored_students' => $this->watchlist()['count'],
        ];
    }

    public function staffWithAccounts(): array
    {
        return DB::table('staff')
            ->join('users', 'users.id', '=', 'staff.user_id')
            ->whereNull('staff.deleted_at')
            ->orderBy('staff.last_name')
            ->get(['users.id', 'staff.first_name', 'staff.last_name'])
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => trim($row->first_name.' '.$row->last_name),
            ])
            ->all();
    }

    public function currentTermId(): ?int
    {
        return Term::query()->where('data_entry_open', true)->value('id')
            ?? Term::query()->orderByDesc('start_date')->value('id');
    }

    /** Categories are configuration: one name, one severity, one allowed list. */
    public function categories()
    {
        return DisciplineCategory::query()
            ->withCount('incidents')
            ->orderBy('severity')
            ->orderBy('name')
            ->get()
            ->map(fn (DisciplineCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'severity' => $category->severity,
                'allowed_consequences' => $category->allowed_consequences ?? [],
                'description' => $category->description,
                'is_active' => $category->is_active,
                'incidents_count' => $category->incidents_count,
            ]);
    }
}
