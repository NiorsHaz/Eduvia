<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CounsellingSession;
use App\Models\Immunization;
use App\Models\MedicationAdministration;
use App\Models\Referral;
use App\Models\Student;
use App\Models\SupportAccommodation;
use App\Models\SupportGoal;
use App\Models\SupportPlan;
use App\Rules\TenantExists;
use App\Services\SupportPlanService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupportController extends Controller
{
    public function __construct(private readonly SupportPlanService $support) {}

    /** Confidential notes exist on the wire only for a holder of support.confidential. */
    private function mayReadNotes(Request $request): bool
    {
        return (bool) $request->user()?->can('support.confidential');
    }

    public function index(Request $request)
    {
        $plans = SupportPlan::query()
            ->with([
                'student:id,first_name,last_name,student_number',
                'owner:id,first_name,last_name',
                'accommodations:id,support_plan_id,type,applies_to',
            ])
            ->withCount('goals')
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->integer('student_id')))
            ->when($request->filled('due_within'), fn ($q) => $q->whereNotNull('review_on')
                ->whereDate('review_on', '<=', today()->addDays($request->integer('due_within'))->toDateString()))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->whereHas('student', fn ($w) => $w->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('student_number', 'like', $term));
            })
            ->orderByRaw('COALESCE(review_on, \'2100-01-01\')')
            ->orderBy('id')
            ->paginate(100);

        return $plans->through(fn (SupportPlan $plan) => $this->payload($plan, $request));
    }

    public function show(Request $request, SupportPlan $plan)
    {
        return $this->detail($plan, $request);
    }

    public function store(Request $request)
    {
        $plan = $this->support->createPlan($this->validated($request, null, true), $request->user());

        return response()->json($this->payload($plan->load('student', 'owner', 'accommodations'), $request), 201);
    }

    public function update(Request $request, SupportPlan $plan)
    {
        $plan = $this->support->updatePlan($plan, $this->validated($request, $plan, false), $request->user());

        return $this->detail($plan->fresh(), $request);
    }

    public function storeGoal(Request $request, SupportPlan $plan)
    {
        $data = $request->validate([
            'description' => 'required|string|max:200',
            'target' => 'nullable|string|max:120',
            'progress' => 'nullable|integer|min:0|max:100',
            'reviewed_on' => 'nullable|date',
        ]);

        $goal = $plan->goals()->create($data);

        activity('support')->performedOn($plan)
            ->withProperties(['goal_id' => $goal->id, 'fields' => array_keys($data)])
            ->log('support_goal.created');

        return response()->json([
            'id' => $goal->id,
            'description' => $goal->description,
            'target' => $goal->target,
            'progress' => $goal->progress,
            'reviewed_on' => $goal->reviewed_on?->toDateString(),
        ], 201);
    }

    public function updateGoal(Request $request, SupportGoal $goal)
    {
        $data = $request->validate([
            'description' => 'sometimes|required|string|max:200',
            'target' => 'nullable|string|max:120',
            'progress' => 'sometimes|required|integer|min:0|max:100',
            'reviewed_on' => 'nullable|date',
        ]);

        $goal->update($data);

        activity('support')->performedOn($goal->plan)
            ->withProperties(['goal_id' => $goal->id, 'fields' => array_keys($data)])
            ->log('support_goal.updated');

        return [
            'id' => $goal->id,
            'description' => $goal->description,
            'target' => $goal->target,
            'progress' => $goal->progress,
            'reviewed_on' => $goal->reviewed_on?->toDateString(),
        ];
    }

    public function storeAccommodation(Request $request, SupportPlan $plan)
    {
        $appliesTo = $request->input('applies_to', 'exams');

        $data = $request->validate([
            'type' => [
                'required',
                Rule::in(SupportAccommodation::TYPES),
                Rule::unique('support_accommodations', 'type')
                    ->where('support_plan_id', $plan->id)
                    ->where('applies_to', $appliesTo),
            ],
            'applies_to' => ['nullable', Rule::in(SupportAccommodation::APPLIES_TO)],
            'note' => 'nullable|string|max:160',
        ]);

        $accommodation = $plan->accommodations()->create($data + ['applies_to' => 'exams']);

        activity('support')->performedOn($plan)
            ->withProperties(['accommodation_id' => $accommodation->id, 'type' => $accommodation->type])
            ->log('support_accommodation.added');

        return response()->json([
            'id' => $accommodation->id,
            'type' => $accommodation->type,
            'applies_to' => $accommodation->applies_to,
            'note' => $accommodation->note,
        ], 201);
    }

    public function destroyAccommodation(SupportAccommodation $accommodation)
    {
        $planId = $accommodation->support_plan_id;
        $type = $accommodation->type;
        $accommodation->delete();

        activity('support')->withProperties(['support_plan_id' => $planId, 'type' => $type])
            ->log('support_accommodation.removed');

        return response()->noContent();
    }

    public function reviews(Request $request)
    {
        $days = min(120, max(1, (int) $request->input('days', 14)));

        return $this->support->reviewsDue($days);
    }

    public function sessions(Request $request)
    {
        // Counselling is confidential end to end: without it, not even the
        // student being followed is listed.
        if (! $this->mayReadNotes($request)) {
            abort(403, 'Reading counselling sessions requires the confidential support permission.');
        }

        $sessions = CounsellingSession::with([
            'student:id,first_name,last_name,student_number',
            'counsellor:id,first_name,last_name',
        ])
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->integer('student_id')))
            ->orderByDesc('held_at')->orderByDesc('id')
            ->paginate(100);

        $mayRead = $this->mayReadNotes($request);

        return $sessions->through(fn (CounsellingSession $session) => [
            'id' => $session->id,
            'student_id' => $session->student_id,
            'student_name' => trim(($session->student?->first_name ?? '').' '.($session->student?->last_name ?? '')),
            'student_number' => $session->student?->student_number,
            'counsellor_staff_id' => $session->counsellor_staff_id,
            'counsellor' => trim(($session->counsellor?->first_name ?? '').' '.($session->counsellor?->last_name ?? '')),
            'held_at' => $session->held_at?->toDateString(),
            'topic' => $session->topic,
            'confidential_summary' => $mayRead ? $session->confidential_summary : null,
            'follow_up_on' => $session->follow_up_on?->toDateString(),
        ]);
    }

    public function storeSession(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', new TenantExists('students')],
            'counsellor_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
            'held_at' => 'required|date',
            'topic' => 'required|string|max:160',
            'confidential_summary' => 'nullable|string|max:4000',
            'follow_up_on' => 'nullable|date|after_or_equal:held_at',
        ]);

        if (filled($data['confidential_summary'] ?? null) && ! $this->mayReadNotes($request)) {
            abort(403, 'Recording a session summary requires the confidential support permission.');
        }

        $session = CounsellingSession::create($data + ['created_by' => $request->user()->id]);

        // The summary is confidential: the audit row records that it exists.
        activity('support')->performedOn($session)
            ->withProperties(['student_id' => $session->student_id, 'has_summary' => filled($session->confidential_summary)])
            ->log('counselling_session.created');

        return response()->json([
            'id' => $session->id,
            'student_id' => $session->student_id,
            'held_at' => $session->held_at?->toDateString(),
            'topic' => $session->topic,
            'follow_up_on' => $session->follow_up_on?->toDateString(),
        ], 201);
    }

    public function referrals(Request $request)
    {
        $referrals = Referral::with('student:id,first_name,last_name,student_number')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->integer('student_id')))
            ->orderByDesc('referred_on')->orderByDesc('id')
            ->paginate(100);

        return $referrals->through(fn (Referral $referral) => $this->referralPayload($referral));
    }

    public function storeReferral(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', new TenantExists('students')],
            'service' => ['required', Rule::in(Referral::SERVICES)],
            'external_contact' => 'nullable|string|max:160',
            'referred_on' => 'required|date',
            'status' => ['nullable', Rule::in(Referral::STATUSES)],
            'outcome' => 'nullable|string|max:4000',
        ]);

        $referral = Referral::create($data + ['created_by' => $request->user()->id]);

        activity('support')->performedOn($referral)
            ->withProperties(['student_id' => $referral->student_id, 'service' => $referral->service])
            ->log('referral.created');

        return response()->json($this->referralPayload($referral->load('student')), 201);
    }

    public function closeReferral(Request $request, Referral $referral)
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['closed', 'cancelled'])],
            'outcome' => 'required|string|max:4000',
            'closed_on' => 'nullable|date',
        ]);

        $referral = $this->support->closeReferral($referral, $data, $request->user());

        return $this->referralPayload($referral->load('student'));
    }

    public function immunizations(Request $request)
    {
        $request->validate(['student_id' => ['required', 'integer', new TenantExists('students')]]);

        return Immunization::with('student:id,first_name,last_name,student_number')
            ->where('student_id', $request->integer('student_id'))
            ->orderByDesc('administered_on')->orderByDesc('id')
            ->get()
            ->map(fn (Immunization $immunization) => [
                'id' => $immunization->id,
                'student_id' => $immunization->student_id,
                'student_name' => trim(($immunization->student?->first_name ?? '').' '.($immunization->student?->last_name ?? '')),
                'vaccine' => $immunization->vaccine,
                'dose' => $immunization->dose,
                'administered_on' => $immunization->administered_on?->toDateString(),
                'provider' => $immunization->provider,
            ]);
    }

    public function storeImmunization(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', new TenantExists('students')],
            'vaccine' => 'required|string|max:80',
            'dose' => 'nullable|string|max:20',
            'administered_on' => 'required|date',
            'provider' => 'nullable|string|max:120',
        ]);

        $immunization = Immunization::create($data + ['recorded_by' => $request->user()->id]);

        activity('support')->withProperties(['student_id' => $immunization->student_id, 'vaccine' => $immunization->vaccine])
            ->log('immunization.recorded');

        return response()->json(['id' => $immunization->id], 201);
    }

    public function medications(Request $request)
    {
        $request->validate(['student_id' => ['required', 'integer', new TenantExists('students')]]);

        return MedicationAdministration::with(['student:id,first_name,last_name', 'giver:id,name'])
            ->where('student_id', $request->integer('student_id'))
            ->orderByDesc('given_at')->orderByDesc('id')
            ->get()
            ->map(fn (MedicationAdministration $administration) => [
                'id' => $administration->id,
                'student_id' => $administration->student_id,
                'student_name' => trim(($administration->student?->first_name ?? '').' '.($administration->student?->last_name ?? '')),
                'medication' => $administration->medication,
                'dose' => $administration->dose,
                'given_at' => $administration->given_at?->toDateTimeString(),
                'given_by' => $administration->giver?->name,
                'notes' => $administration->notes,
            ]);
    }

    public function storeMedication(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', new TenantExists('students')],
            'medication' => 'required|string|max:100',
            'dose' => 'required|string|max:40',
            'given_at' => 'required|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        $administration = MedicationAdministration::create($data + ['given_by' => $request->user()->id]);

        activity('support')->withProperties(['student_id' => $administration->student_id, 'medication' => $administration->medication])
            ->log('medication.administered');

        return response()->json(['id' => $administration->id], 201);
    }

    private function validated(Request $request, ?SupportPlan $plan, bool $creating): array
    {
        $rules = [
            'student_id' => [$creating ? 'required' : 'sometimes', 'integer', new TenantExists('students')],
            'type' => [$creating ? 'required' : 'sometimes', Rule::in(SupportPlan::TYPES)],
            'status' => ['sometimes', Rule::in(SupportPlan::STATUSES)],
            'started_on' => [$creating ? 'required' : 'sometimes', 'date'],
            'review_on' => 'nullable|date',
            'owner_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
        ];

        // Writing notes is the confidential permission; everyone else cannot even
        // submit them.
        if ($this->mayReadNotes($request)) {
            $rules['confidential_notes'] = 'nullable|string|max:8000';
        }

        $data = $request->validate($rules);

        // A review date can never precede the plan start, whichever field moved.
        $startedOn = $data['started_on'] ?? $plan?->started_on?->toDateString();
        if ($startedOn && filled($data['review_on'] ?? null) && $data['review_on'] < $startedOn) {
            throw ValidationException::withMessages([
                'review_on' => 'The review date must be on or after the start date.',
            ]);
        }

        if ($creating && ! isset($data['status'])) {
            $data['status'] = 'active';
        }

        return $data;
    }

    /** The full plan as a screen needs it, with notes only for the confidential permission. */
    private function detail(SupportPlan $plan, Request $request): array
    {
        $plan->load([
            'student:id,first_name,last_name,student_number',
            'owner:id,first_name,last_name',
            'goals',
            'accommodations',
        ]);

        return [
            ...$this->payload($plan, $request),
            'confidential_notes' => $this->mayReadNotes($request) ? $plan->confidential_notes : null,
            'goals' => $plan->goals->map(fn (SupportGoal $goal) => [
                'id' => $goal->id,
                'description' => $goal->description,
                'target' => $goal->target,
                'progress' => $goal->progress,
                'reviewed_on' => $goal->reviewed_on?->toDateString(),
            ]),
            'accommodations' => $plan->accommodations->map(fn (SupportAccommodation $accommodation) => [
                'id' => $accommodation->id,
                'type' => $accommodation->type,
                'applies_to' => $accommodation->applies_to,
                'note' => $accommodation->note,
            ]),
        ];
    }

    private function payload(SupportPlan $plan, Request $request): array
    {
        return [
            'id' => $plan->id,
            'student_id' => $plan->student_id,
            'student_name' => trim(($plan->student?->first_name ?? '').' '.($plan->student?->last_name ?? '')),
            'student_number' => $plan->student?->student_number,
            'type' => $plan->type,
            'status' => $plan->status,
            'started_on' => $plan->started_on?->toDateString(),
            'review_on' => $plan->review_on?->toDateString(),
            'review_overdue' => $plan->isReviewDue(),
            'review_due_soon' => $plan->isReviewDue(14),
            'owner_staff_id' => $plan->owner_staff_id,
            'owner' => trim(($plan->owner?->first_name ?? '').' '.($plan->owner?->last_name ?? '')),
            'accommodations' => $plan->accommodations->map(fn (SupportAccommodation $accommodation) => [
                'id' => $accommodation->id,
                'type' => $accommodation->type,
                'applies_to' => $accommodation->applies_to,
                'note' => $accommodation->note,
            ])->values(),
            'goals_count' => (int) ($plan->goals_count ?? $plan->goals()->count()),
        ];
    }

    private function referralPayload(Referral $referral): array
    {
        return [
            'id' => $referral->id,
            'student_id' => $referral->student_id,
            'student_name' => trim(($referral->student?->first_name ?? '').' '.($referral->student?->last_name ?? '')),
            'student_number' => $referral->student?->student_number,
            'service' => $referral->service,
            'external_contact' => $referral->external_contact,
            'referred_on' => $referral->referred_on?->toDateString(),
            'status' => $referral->status,
            'outcome' => $referral->outcome,
            'closed_on' => $referral->closed_on?->toDateString(),
        ];
    }
}
