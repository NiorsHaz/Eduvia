<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityEvent;
use App\Models\ActivityMember;
use App\Rules\TenantExists;
use App\Services\ActivityService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ActivityController extends Controller
{
    public function __construct(private readonly ActivityService $activities) {}

    public function index()
    {
        return $this->activities->activities();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(Activity::TYPES)],
            'title' => 'required|string|max:160',
            'term_id' => ['nullable', 'integer', new TenantExists('terms')],
            'advisor_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
            'charter_document_id' => ['nullable', 'integer', new TenantExists('documents')],
            'capacity' => 'nullable|integer|min:1',
            'fee_amount' => 'nullable|integer|min:0',
            'is_active' => 'sometimes|boolean',
            'description' => 'nullable|string|max:4000',
        ]);

        return response()->json($this->activities->storeActivity($data, $request->user()), 201);
    }

    public function update(Request $request, Activity $activity)
    {
        $data = $request->validate([
            'type' => ['sometimes', Rule::in(Activity::TYPES)],
            'title' => 'sometimes|string|max:160',
            'term_id' => ['nullable', 'integer', new TenantExists('terms')],
            'advisor_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
            'charter_document_id' => ['nullable', 'integer', new TenantExists('documents')],
            'capacity' => 'nullable|integer|min:1',
            'fee_amount' => 'nullable|integer|min:0',
            'is_active' => 'sometimes|boolean',
            'description' => 'nullable|string|max:4000',
        ]);

        return $this->activities->updateActivity($activity, $data, $request->user());
    }

    public function members(Activity $activity)
    {
        return $this->activities->members($activity);
    }

    public function addMember(Request $request, Activity $activity)
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', new TenantExists('students')],
            'role' => ['sometimes', Rule::in(ActivityMember::ROLES)],
            'joined_on' => 'nullable|date',
            'force' => 'sometimes|boolean',
        ]);

        return response()->json($this->activities->addMember($activity, $data, $request->user()), 201);
    }

    public function removeMember(ActivityMember $member)
    {
        return $this->activities->removeMember($member, request()->user());
    }

    public function checkEligibility(Request $request)
    {
        $data = $request->validate(['student_id' => ['required', 'integer', new TenantExists('students')]]);
        [$ok, $reason] = $this->activities->checkEligibility((int) $data['student_id']);

        return ['eligible' => $ok, 'reason' => $reason];
    }

    public function events(Activity $activity)
    {
        return $this->activities->events($activity);
    }

    public function storeEvent(Request $request, Activity $activity)
    {
        $data = $request->validate([
            'title' => 'nullable|string|max:160',
            'starts_at' => 'required|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'location' => 'nullable|string|max:160',
            'transport_mode' => ['nullable', Rule::in(ActivityEvent::TRANSPORT)],
            'risk_assessment_document_id' => ['nullable', 'integer', new TenantExists('documents')],
            'consents_required' => 'sometimes|boolean',
            'status' => ['sometimes', Rule::in(ActivityEvent::STATUSES)],
            'notes' => 'nullable|string|max:2000',
        ]);
        $data['activity_id'] = $activity->id;

        return response()->json($this->activities->storeEvent($data, $request->user()), 201);
    }

    public function updateEvent(Request $request, ActivityEvent $event)
    {
        $data = $request->validate([
            'title' => 'nullable|string|max:160',
            'starts_at' => 'sometimes|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'location' => 'nullable|string|max:160',
            'transport_mode' => ['nullable', Rule::in(ActivityEvent::TRANSPORT)],
            'risk_assessment_document_id' => ['nullable', 'integer', new TenantExists('documents')],
            'consents_required' => 'sometimes|boolean',
            'status' => ['sometimes', Rule::in(ActivityEvent::STATUSES)],
            'notes' => 'nullable|string|max:2000',
        ]);

        return $this->activities->updateEvent($event, $data, $request->user());
    }

    public function consents(ActivityEvent $event)
    {
        return $this->activities->consents($event);
    }

    public function recordConsent(Request $request, ActivityEvent $event)
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', new TenantExists('students')],
            'guardian_id' => ['required', 'integer', new TenantExists('guardians')],
            'signed_at' => 'nullable|date',
            'medical_snapshot' => 'nullable|string|max:2000',
        ]);

        return response()->json($this->activities->recordConsent($event, $data, $request->user()), 201);
    }

    public function studentActivities(int $student)
    {
        return $this->activities->studentActivities($student);
    }
}
