<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\EquityFlag;
use App\Models\GradingPolicy;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermResult;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Area 18: equity, inclusion and student voice.
 *
 * The report is aggregate only: no name, student number or id leaves this class.
 * A group of fewer than five students is never given a rate, because a rate over
 * four children identifies them.
 */
class EquityReportService
{
    public const MIN_GROUP = 5;

    public const DIMENSIONS = [
        'gender' => 'Genre',
        'level' => 'Niveau',
        'category' => 'Catégorie',
        'flag' => 'Marqueur d’équité',
    ];

    public const METRICS = [
        'enrolment' => ['label' => 'Effectif inscrit', 'unit' => 'élèves', 'kind' => 'count'],
        'attendance' => ['label' => 'Taux de présence', 'unit' => '%', 'kind' => 'rate'],
        'pass_rate' => ['label' => 'Taux de réussite', 'unit' => '%', 'kind' => 'rate'],
        'discipline' => ['label' => 'Incidents pour 100 élèves', 'unit' => 'pour 100', 'kind' => 'rate'],
        'exclusions' => ['label' => 'Exclusions pour 100 élèves', 'unit' => 'pour 100', 'kind' => 'rate'],
        'fee_waivers' => ['label' => 'Élèves bénéficiant d’une remise', 'unit' => '%', 'kind' => 'rate'],
    ];

    /** A group this far from the whole-school rate is a gap worth a conversation. */
    public const GAP_FACTOR = 1.5;

    public const GAP_POINTS = 10.0;

    public function report(?int $termId = null, string $dimension = 'gender'): array
    {
        if (! isset(self::DIMENSIONS[$dimension])) {
            throw ValidationException::withMessages(['dimension' => 'Dimension inconnue.']);
        }

        $termId = $termId ?: $this->currentTermId();

        $population = Student::query()
            ->where('status', 'enrolled')
            ->with(['category:id,name', 'currentEnrollment.classroom.level:id,name'])
            ->get(['id', 'gender', 'student_category_id']);

        $flags = $this->flagsByStudent();
        $facts = $this->facts($population, $termId);

        $buckets = [];

        foreach ($population as $student) {
            foreach ($this->keysFor($student, $dimension, $flags) as $key => $label) {
                $bucket = $buckets[$key] ?? [
                    'key' => $key,
                    'label' => $label,
                    'counters' => $this->emptyCounters(),
                ];

                $bucket['counters'] = $this->addFacts($bucket['counters'], $facts[$student->id]);
                $buckets[$key] = $bucket;
            }
        }

        $referenceCounters = $this->emptyCounters();
        foreach ($facts as $fact) {
            $referenceCounters = $this->addFacts($referenceCounters, $fact);
        }

        $reference = $this->payloadFor($referenceCounters);

        $groups = collect($buckets)
            ->sortBy('label')
            ->map(fn (array $bucket) => [
                'key' => $bucket['key'],
                'label' => $bucket['label'],
                ...$this->payloadFor($bucket['counters']),
            ])
            ->values()
            ->all();

        return [
            'dimension' => $dimension,
            'dimension_label' => self::DIMENSIONS[$dimension],
            'dimensions' => collect(self::DIMENSIONS)
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])
                ->values()
                ->all(),
            'metrics' => collect(self::METRICS)
                ->map(fn (array $definition, string $key) => ['key' => $key, ...$definition])
                ->values()
                ->all(),
            'term_id' => $termId,
            'generated_at' => now()->toDateTimeString(),
            'thresholds' => [
                'min_group' => self::MIN_GROUP,
                'gap_factor' => self::GAP_FACTOR,
                'gap_points' => self::GAP_POINTS,
            ],
            'population' => $reference,
            'groups' => $groups,
            'alerts' => $this->alerts($groups, $reference),
        ];
    }

    /** One query per metric, resolved for the whole population at once. */
    private function facts($population, ?int $termId): array
    {
        $ids = $population->pluck('id')->all();
        $tenantId = app(TenantContext::class)->id();

        $attendance = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.session_id')
            ->where('r.school_id', $tenantId)
            ->where('s.school_id', $tenantId)
            ->whereIn('r.student_id', $ids)
            ->when($termId, fn ($query) => $query->where('s.term_id', $termId))
            ->groupBy('r.student_id')
            ->selectRaw("r.student_id, COUNT(*) as marked, SUM(CASE WHEN r.status IN ('present', 'late') THEN 1 ELSE 0 END) as attended")
            ->get()
            ->keyBy('student_id');

        $passMark = (float) (GradingPolicy::query()->where('is_active', true)->value('pass_mark') ?? 10);

        $results = TermResult::query()
            ->whereIn('student_id', $ids)
            ->whereNotNull('average')
            ->when($termId, fn ($query) => $query->where('term_id', $termId))
            ->get(['student_id', 'average'])
            ->keyBy('student_id');

        $incidents = DB::table('discipline_incidents')
            ->where('school_id', $tenantId)
            ->whereIn('student_id', $ids)
            ->when($termId, fn ($query) => $query->where('term_id', $termId))
            ->groupBy('student_id')
            ->selectRaw('student_id, COUNT(*) as total')
            ->pluck('total', 'student_id');

        $exclusions = DB::table('discipline_actions as a')
            ->join('discipline_incidents as i', 'i.id', '=', 'a.discipline_incident_id')
            ->where('a.school_id', $tenantId)
            ->where('i.school_id', $tenantId)
            ->whereIn('i.student_id', $ids)
            ->where('a.type', 'expulsion')
            ->when($termId, fn ($query) => $query->where('i.term_id', $termId))
            ->groupBy('i.student_id')
            ->selectRaw('i.student_id, COUNT(*) as total')
            ->pluck('total', 'i.student_id');

        $yearId = AcademicYear::query()->where('is_current', true)->value('id');

        $waivers = DB::table('student_discounts')
            ->where('school_id', $tenantId)
            ->whereIn('student_id', $ids)
            ->where('status', 'approved')
            ->when($yearId, fn ($query) => $query->where('academic_year_id', $yearId))
            ->groupBy('student_id')
            ->selectRaw('student_id, COUNT(*) as total')
            ->pluck('total', 'student_id');

        $facts = [];

        foreach ($population as $student) {
            $id = $student->id;
            $result = $results->get($id);

            $facts[$id] = [
                'marked' => (int) ($attendance->get($id)->marked ?? 0),
                'attended' => (int) ($attendance->get($id)->attended ?? 0),
                'results' => $result ? 1 : 0,
                'passed' => $result && (float) $result->average >= $passMark ? 1 : 0,
                'incidents' => (int) ($incidents[$id] ?? 0),
                'exclusions' => (int) ($exclusions[$id] ?? 0),
                'waiver' => (int) ($waivers[$id] ?? 0) > 0 ? 1 : 0,
            ];
        }

        return $facts;
    }

    private function emptyCounters(): array
    {
        return [
            'students' => 0,
            'marked' => 0,
            'attended' => 0,
            'results' => 0,
            'passed' => 0,
            'incidents' => 0,
            'exclusions' => 0,
            'waivers' => 0,
        ];
    }

    private function addFacts(array $counters, array $fact): array
    {
        $counters['students']++;
        $counters['marked'] += $fact['marked'];
        $counters['attended'] += $fact['attended'];
        $counters['results'] += $fact['results'];
        $counters['passed'] += $fact['passed'];
        $counters['incidents'] += $fact['incidents'];
        $counters['exclusions'] += $fact['exclusions'];
        $counters['waivers'] += $fact['waiver'];

        return $counters;
    }

    /**
     * Suppression lives here, not in the view: an API consumer cannot ask for a
     * rate the report refuses to compute.
     */
    private function payloadFor(array $counters): array
    {
        $students = $counters['students'];
        $suppressed = $students < self::MIN_GROUP;

        $rate = function (int $numerator, int $denominator, float $multiplier = 100.0) use ($suppressed): ?float {
            if ($suppressed || $denominator === 0) {
                return null;
            }

            return round($numerator / $denominator * $multiplier, 1);
        };

        return [
            'students' => $students,
            'suppressed' => $suppressed,
            'metrics' => [
                'enrolment' => [
                    'value' => $students,
                    'numerator' => $students,
                    'denominator' => $students,
                    'suppressed' => false,
                ],
                'attendance' => [
                    'value' => $rate($counters['attended'], $counters['marked']),
                    'numerator' => $counters['attended'],
                    'denominator' => $counters['marked'],
                    'suppressed' => $suppressed,
                ],
                'pass_rate' => [
                    'value' => $rate($counters['passed'], $counters['results']),
                    'numerator' => $counters['passed'],
                    'denominator' => $counters['results'],
                    'suppressed' => $suppressed,
                ],
                'discipline' => [
                    'value' => $rate($counters['incidents'], $students),
                    'numerator' => $counters['incidents'],
                    'denominator' => $students,
                    'suppressed' => $suppressed,
                ],
                'exclusions' => [
                    'value' => $rate($counters['exclusions'], $students),
                    'numerator' => $counters['exclusions'],
                    'denominator' => $students,
                    'suppressed' => $suppressed,
                ],
                'fee_waivers' => [
                    'value' => $rate($counters['waivers'], $students),
                    'numerator' => $counters['waivers'],
                    'denominator' => $students,
                    'suppressed' => $suppressed,
                ],
            ],
        ];
    }

    /** Every gap carries both rates and the counts they were computed from. */
    private function alerts(array $groups, array $reference): array
    {
        $alerts = [];

        foreach ($groups as $group) {
            if ($group['suppressed']) {
                continue;
            }

            foreach ($group['metrics'] as $key => $metric) {
                if ($key === 'enrolment' || $metric['value'] === null) {
                    continue;
                }

                $baseline = $reference['metrics'][$key]['value'] ?? null;

                if ($baseline === null) {
                    continue;
                }

                $alert = null;

                if (in_array($key, ['discipline', 'exclusions'], true)) {
                    if ($baseline > 0 && $metric['value'] >= $baseline * self::GAP_FACTOR) {
                        $alert = [
                            'kind' => 'ratio',
                            'ratio' => round($metric['value'] / $baseline, 2),
                        ];
                    }
                } elseif ($baseline - $metric['value'] >= self::GAP_POINTS) {
                    $alert = [
                        'kind' => 'points',
                        'gap_points' => round($baseline - $metric['value'], 1),
                    ];
                }

                if ($alert === null) {
                    continue;
                }

                $alerts[] = [
                    'metric' => $key,
                    'metric_label' => self::METRICS[$key]['label'] ?? $key,
                    'unit' => self::METRICS[$key]['unit'] ?? '',
                    'dimension' => $group['key'],
                    'group' => $group['label'],
                    'group_value' => $metric['value'],
                    'reference_value' => $baseline,
                    'group_numerator' => $metric['numerator'],
                    'group_denominator' => $metric['denominator'],
                    'reference_numerator' => $reference['metrics'][$key]['numerator'],
                    'reference_denominator' => $reference['metrics'][$key]['denominator'],
                    'students' => $group['students'],
                    ...$alert,
                ];
            }
        }

        usort($alerts, fn (array $a, array $b) => ($b['ratio'] ?? $b['gap_points'] ?? 0) <=> ($a['ratio'] ?? $a['gap_points'] ?? 0));

        return $alerts;
    }

    /** A student may sit in more than one flag group; that is the point of the marker. */
    private function keysFor(Student $student, string $dimension, array $flags): array
    {
        return match ($dimension) {
            'gender' => match ($student->gender) {
                'male' => ['male' => 'Garçons'],
                'female' => ['female' => 'Filles'],
                default => ['unspecified' => 'Non renseigné'],
            },
            'level' => $this->levelKey($student),
            'category' => [
                'category-'.($student->student_category_id ?? 'none') => $student->category?->name ?? 'Sans catégorie',
            ],
            'flag' => collect($flags[$student->id] ?? [])
                ->mapWithKeys(fn (string $type) => ['flag-'.$type => EquityFlag::TYPES[$type] ?? $type])
                ->all(),
            default => [],
        };
    }

    private function levelKey(Student $student): array
    {
        $level = $student->currentEnrollment?->classroom?->level;

        return $level
            ? ['level-'.$level->id => $level->name]
            : ['level-none' => 'Non affecté'];
    }

    private function flagsByStudent(): array
    {
        return EquityFlag::query()
            ->where('is_active', true)
            ->get(['student_id', 'type'])
            ->groupBy('student_id')
            ->map(fn ($rows) => $rows->pluck('type')->all())
            ->all();
    }

    /** The flag register itself: kept apart from the report, audited on every write. */
    public function flags(?int $studentId = null): array
    {
        return EquityFlag::query()
            ->with(['student:id,first_name,last_name,student_number', 'creator:id,name'])
            ->when($studentId, fn ($query) => $query->where('student_id', $studentId))
            ->orderByDesc('id')
            ->get()
            ->map(fn (EquityFlag $flag) => [
                'id' => $flag->id,
                'student_id' => $flag->student_id,
                'student_name' => trim(($flag->student?->first_name ?? '').' '.($flag->student?->last_name ?? '')),
                'student_number' => $flag->student?->student_number,
                'type' => $flag->type,
                'type_label' => EquityFlag::TYPES[$flag->type] ?? $flag->type,
                'note' => $flag->confidential && ! $flag->is_active ? null : $flag->note,
                'confidential' => $flag->confidential,
                'is_active' => $flag->is_active,
                'created_by' => $flag->creator?->name,
                'created_at' => $flag->created_at?->toDateTimeString(),
            ])
            ->all();
    }

    public function recordFlag(array $data, User $actor): EquityFlag
    {
        $flag = EquityFlag::updateOrCreate(
            ['student_id' => $data['student_id'], 'type' => $data['type']],
            [
                'note' => $data['note'] ?? null,
                'confidential' => $data['confidential'] ?? true,
                'is_active' => true,
                'created_by' => $actor->id,
            ]
        );

        // The note is confidential: the audit trail records that a flag exists, not why.
        activity('equity')
            ->performedOn($flag)
            ->causedBy($actor)
            ->withProperties(['student_id' => $flag->student_id, 'type' => $flag->type, 'confidential' => $flag->confidential])
            ->log('equity_flag.recorded');

        return $flag;
    }

    public function revokeFlag(EquityFlag $flag, User $actor): EquityFlag
    {
        $flag->forceFill(['is_active' => false])->save();

        activity('equity')
            ->performedOn($flag)
            ->causedBy($actor)
            ->withProperties(['student_id' => $flag->student_id, 'type' => $flag->type])
            ->log('equity_flag.revoked');

        return $flag;
    }

    public function currentTermId(): ?int
    {
        return Term::query()->where('data_entry_open', true)->value('id')
            ?? Term::query()->orderByDesc('start_date')->value('id');
    }
}
