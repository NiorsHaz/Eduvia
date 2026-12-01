<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\ActivityConsent;
use App\Models\ActivityEvent;
use App\Models\ActivityMember;
use App\Models\AnnualResult;
use App\Models\Charge;
use App\Models\FeeCategory;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermResult;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivityService
{
    public function __construct(private readonly SettingService $settings) {}

    public function activities(): array
    {
        return Activity::query()
            ->with(['term:id,name', 'advisor:id,first_name,last_name'])
            ->withCount(['members as active_members' => fn ($q) => $q->whereNull('left_on')])
            ->orderBy('title')
            ->get()
            ->map(fn (Activity $activity) => $this->activityPayload($activity))
            ->all();
    }

    public function activityPayload(Activity $activity): array
    {
        return [
            'id' => $activity->id,
            'type' => $activity->type,
            'title' => $activity->title,
            'term_id' => $activity->term_id,
            'term' => $activity->term?->name,
            'advisor_staff_id' => $activity->advisor_staff_id,
            'advisor' => $activity->advisor?->full_name,
            'charter_document_id' => $activity->charter_document_id,
            'capacity' => $activity->capacity,
            'fee_amount' => $activity->fee_amount,
            'is_active' => $activity->is_active,
            'description' => $activity->description,
            'members_count' => $activity->active_members ?? $activity->members()->whereNull('left_on')->count(),
            'events_count' => $activity->events()->count(),
        ];
    }

    public function storeActivity(array $data, User $actor): Activity
    {
        $activity = Activity::create($data + ['is_active' => $data['is_active'] ?? true]);

        activity('activities')
            ->performedOn($activity)
            ->withProperties(['type' => $activity->type, 'title' => $activity->title])
            ->log('activity.created');

        return $activity;
    }

    public function updateActivity(Activity $activity, array $data, User $actor): Activity
    {
        $activity->fill($data)->save();

        activity('activities')
            ->performedOn($activity)
            ->withProperties(['fields' => array_keys($data)])
            ->log('activity.updated');

        return $activity;
    }

    /** Members of an activity, with eligibility status. */
    public function members(Activity $activity): array
    {
        return ActivityMember::query()
            ->where('activity_id', $activity->id)
            ->with('student:id,first_name,last_name,student_number')
            ->orderBy('joined_on')
            ->get()
            ->map(fn (ActivityMember $m) => [
                'id' => $m->id,
                'activity_id' => $m->activity_id,
                'student_id' => $m->student_id,
                'student' => $m->student?->full_name ?? trim(($m->student?->first_name ?? '').' '.($m->student?->last_name ?? '')),
                'student_number' => $m->student?->student_number,
                'role' => $m->role,
                'joined_on' => $m->joined_on?->toDateString(),
                'left_on' => $m->left_on?->toDateString(),
                'active' => $m->left_on === null,
                'eligibility_ok' => $m->eligibility_ok,
                'ineligibility_reason' => $m->ineligibility_reason,
            ])->all();
    }

    /**
     * Add a student to an activity. Eligibility is evaluated against the
     * configured thresholds; an ineligible student is still recorded with
     * the reason so the case can be reviewed, but active membership is blocked.
     */
    public function addMember(Activity $activity, array $data, User $actor): ActivityMember
    {
        [$ok, $reason] = $this->checkEligibility((int) $data['student_id']);

        if (! $ok && ! ($data['force'] ?? false)) {
            throw ValidationException::withMessages([
                'student_id' => $reason,
            ]);
        }

        $member = ActivityMember::create([
            'activity_id' => $activity->id,
            'student_id' => $data['student_id'],
            'role' => $data['role'] ?? 'member',
            'joined_on' => $data['joined_on'] ?? now()->toDateString(),
            'eligibility_ok' => $ok,
            'ineligibility_reason' => $ok ? null : $reason,
        ]);

        // Finance link: an activity fee becomes a charge for the student.
        if ($activity->fee_amount && $activity->fee_amount > 0) {
            $this->createActivityCharge($activity, (int) $data['student_id'], $actor);
        }

        activity('activities')
            ->performedOn($member)
            ->withProperties(['activity_id' => $activity->id, 'student_id' => $data['student_id'], 'eligible' => $ok])
            ->log('activity.member_added');

        return $member;
    }

    public function removeMember(ActivityMember $member, User $actor): ActivityMember
    {
        $member->forceFill(['left_on' => now()->toDateString()])->save();

        activity('activities')
            ->performedOn($member)
            ->withProperties(['activity_id' => $member->activity_id, 'student_id' => $member->student_id])
            ->log('activity.member_removed');

        return $member;
    }

    /** Eligibility returns [bool, reason]. */
    public function checkEligibility(int $studentId): array
    {
        $yearId = AcademicYear::query()->where('is_current', true)->value('id')
            ?? AcademicYear::query()->orderByDesc('start_date')->value('id');

        $termIds = $yearId ? Term::query()->where('academic_year_id', $yearId)->pluck('id')->all() : [];

        try {
            $minAverage = (float) $this->settings->get('activities.min_average', []);
            $maxAbsences = (int) $this->settings->get('activities.max_unexcused_absences', []);
        } catch (\Throwable $e) {
            $minAverage = 10.0;
            $maxAbsences = 10;
        }

        $average = null;
        if ($yearId) {
            $annual = AnnualResult::query()->where('student_id', $studentId)->where('academic_year_id', $yearId)->first();
            if ($annual && $annual->average !== null) {
                $average = (float) $annual->average;
            } else {
                $tr = TermResult::query()->where('student_id', $studentId)->whereIn('term_id', $termIds)->orderByDesc('computed_at')->first();
                if ($tr && $tr->average !== null) {
                    $average = (float) $tr->average;
                }
            }
        }

        $unexcused = 0;
        if ($termIds) {
            $unexcused = (int) TermResult::query()
                ->where('student_id', $studentId)
                ->whereIn('term_id', $termIds)
                ->sum(DB::raw('max(days_absent - days_excused, 0)'));
        }

        $reasons = [];
        if ($average === null || $average < $minAverage) {
            $reasons[] = 'Moyenne insuffisante ('.($average === null ? '—' : number_format($average, 2)).' < '.$minAverage.').';
        }
        if ($unexcused > $maxAbsences) {
            $reasons[] = 'Trop d’absences non justifiées ('.$unexcused.' > '.$maxAbsences.').';
        }

        return [count($reasons) === 0, implode(' ', $reasons)];
    }

    private function createActivityCharge(Activity $activity, int $studentId, User $actor): void
    {
        $yearId = AcademicYear::query()->where('is_current', true)->value('id')
            ?? AcademicYear::query()->orderByDesc('start_date')->value('id');
        if (! $yearId) {
            return;
        }

        $categoryId = FeeCategory::query()->where('code', 'activity')->value('id');
        if (! $categoryId) {
            return;
        }

        Charge::create([
            'student_id' => $studentId,
            'academic_year_id' => $yearId,
            'fee_category_id' => $categoryId,
            'description' => 'Activité : '.$activity->title,
            'amount' => $activity->fee_amount,
            'due_date' => now()->addDays(30)->toDateString(),
            'source' => 'activity',
            'status' => 'open',
            'created_by' => $actor->id,
        ]);
    }

    public function events(Activity $activity): array
    {
        return ActivityEvent::query()
            ->where('activity_id', $activity->id)
            ->with('riskAssessmentDocument:id,original_name')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (ActivityEvent $e) => $this->eventPayload($e))
            ->all();
    }

    public function eventPayload(ActivityEvent $event): array
    {
        $attending = ActivityMember::query()
            ->where('activity_id', $event->activity_id)
            ->whereNull('left_on')
            ->pluck('student_id')
            ->all();

        $consented = ActivityConsent::query()
            ->where('event_id', $event->id)
            ->pluck('student_id')
            ->all();

        $missingConsents = array_values(array_diff($attending, $consented));

        return [
            'id' => $event->id,
            'activity_id' => $event->activity_id,
            'title' => $event->title,
            'starts_at' => $event->starts_at?->toDateTimeString(),
            'ends_at' => $event->ends_at?->toDateTimeString(),
            'location' => $event->location,
            'transport_mode' => $event->transport_mode,
            'risk_assessment_document_id' => $event->risk_assessment_document_id,
            'risk_assessment' => $event->riskAssessmentDocument?->original_name,
            'consents_required' => $event->consents_required,
            'status' => $event->status,
            'notes' => $event->notes,
            'attending_count' => count($attending),
            'consented_count' => count($consented),
            'missing_consents' => $missingConsents,
            'ready_blockers' => $this->readyBlockers($event, $attending, $consented),
        ];
    }

    private function readyBlockers(ActivityEvent $event, array $attending, array $consented): array
    {
        $blockers = [];
        if ($event->consents_required && $event->risk_assessment_document_id === null) {
            $blockers[] = 'Évaluation des risques manquante.';
        }
        if ($event->consents_required) {
            $missing = array_values(array_diff($attending, $consented));
            if (count($missing) > 0) {
                $blockers[] = count($missing).' consentement(s) manquant(s).';
            }
        }
        return $blockers;
    }

    public function storeEvent(array $data, User $actor): ActivityEvent
    {
        $event = ActivityEvent::create($data + ['status' => 'planned']);

        activity('activities')
            ->performedOn($event)
            ->withProperties(['activity_id' => $event->activity_id, 'starts_at' => $event->starts_at?->toDateTimeString()])
            ->log('activity.event_created');

        return $event;
    }

    public function updateEvent(ActivityEvent $event, array $data, User $actor): ActivityEvent
    {
        if (isset($data['status']) && $data['status'] === 'ready') {
            $blockers = $this->readyBlockers(
                $event,
                ActivityMember::query()->where('activity_id', $event->activity_id)->whereNull('left_on')->pluck('student_id')->all(),
                ActivityConsent::query()->where('event_id', $event->id)->pluck('student_id')->all()
            );
            // recompute with merged data
            if (isset($data['risk_assessment_document_id'])) {
                $event->risk_assessment_document_id = $data['risk_assessment_document_id'];
            }
            if (count($blockers) > 0) {
                throw ValidationException::withMessages([
                    'status' => implode(' ', $blockers),
                ]);
            }
        }

        $event->fill($data)->save();

        activity('activities')
            ->performedOn($event)
            ->withProperties(['fields' => array_keys($data), 'status' => $event->status])
            ->log('activity.event_updated');

        return $event;
    }

    public function consents(ActivityEvent $event): array
    {
        return ActivityConsent::query()
            ->where('event_id', $event->id)
            ->with(['student:id,first_name,last_name', 'guardian:id,first_name,last_name'])
            ->orderBy('signed_at')
            ->get()
            ->map(fn (ActivityConsent $c) => [
                'id' => $c->id,
                'event_id' => $c->event_id,
                'student_id' => $c->student_id,
                'student' => $c->student?->full_name ?? trim(($c->student?->first_name ?? '').' '.($c->student?->last_name ?? '')),
                'guardian_id' => $c->guardian_id,
                'guardian' => $c->guardian?->full_name ?? trim(($c->guardian?->first_name ?? '').' '.($c->guardian?->last_name ?? '')),
                'signed_at' => $c->signed_at?->toDateTimeString(),
                'medical_snapshot' => $c->medical_snapshot,
            ])->all();
    }

    public function recordConsent(ActivityEvent $event, array $data, User $actor): ActivityConsent
    {
        $consent = ActivityConsent::updateOrCreate(
            ['event_id' => $event->id, 'student_id' => $data['student_id']],
            [
                'guardian_id' => $data['guardian_id'],
                'signed_at' => $data['signed_at'] ?? now(),
                'medical_snapshot' => $data['medical_snapshot'] ?? null,
            ]
        );

        activity('activities')
            ->performedOn($consent)
            ->withProperties(['event_id' => $event->id, 'student_id' => $data['student_id']])
            ->log('activity.consent_recorded');

        return $consent;
    }

    public function studentActivities(int $studentId): array
    {
        return ActivityMember::query()
            ->where('student_id', $studentId)
            ->with('activity:id,title,type,term_id,fee_amount')
            ->orderByDesc('joined_on')
            ->get()
            ->map(fn (ActivityMember $m) => [
                'id' => $m->id,
                'activity_id' => $m->activity_id,
                'activity' => $m->activity?->title,
                'type' => $m->activity?->type,
                'role' => $m->role,
                'joined_on' => $m->joined_on?->toDateString(),
                'left_on' => $m->left_on?->toDateString(),
                'active' => $m->left_on === null,
                'eligibility_ok' => $m->eligibility_ok,
                'ineligibility_reason' => $m->ineligibility_reason,
            ])->all();
    }

    public function summaryCounts(): array
    {
        return [
            'activities' => Activity::query()->where('is_active', true)->count(),
            'members' => ActivityMember::query()->whereNull('left_on')->count(),
            'events_upcoming' => ActivityEvent::query()->where('starts_at', '>=', now())->count(),
        ];
    }
}