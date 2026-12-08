<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Drill;
use App\Models\EmergencyPlan;
use App\Models\SafeguardingCheck;
use App\Models\SafetyIncident;
use App\Models\Visitor;
use App\Rules\TenantExists;
use App\Services\SafetyService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SafetyController extends Controller
{
    public function __construct(private readonly SafetyService $safety) {}

    public function plans()
    {
        return $this->safety->plans();
    }

    public function storePlan(Request $request)
    {
        $plan = $this->safety->storePlan($this->validatedPlan($request), $request->user());

        return response()->json($plan, 201);
    }

    public function updatePlan(Request $request, EmergencyPlan $plan)
    {
        return $this->safety->updatePlan($plan, $this->validatedPlan($request), $request->user());
    }

    public function drills()
    {
        return $this->safety->drills();
    }

    /** Either a scheduled exercise, or one already held with its findings. */
    public function storeDrill(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(Drill::TYPES)],
            'scheduled_on' => 'nullable|date',
            'held_at' => 'nullable|date',
            'duration_minutes' => 'nullable|integer|min:1|max:600',
            'participants' => 'nullable|integer|min:0',
            'findings' => 'nullable|string|max:4000',
        ]);

        $drill = $this->safety->recordDrill($data, $request->user());

        return response()->json($this->safety->drillPayload($drill), 201);
    }

    /** A scheduled drill has been held: it now needs its findings. */
    public function markDrillHeld(Request $request, Drill $drill)
    {
        $data = $request->validate([
            'held_at' => 'required|date',
            'duration_minutes' => 'nullable|integer|min:1|max:600',
            'participants' => 'nullable|integer|min:0',
            'findings' => 'required|string|max:4000',
        ]);

        $drill = $this->safety->markHeld($drill, $data, $request->user());

        return $this->safety->drillPayload($drill);
    }

    public function visitors()
    {
        return $this->safety->visitors();
    }

    public function signInVisitor(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'organisation' => 'nullable|string|max:120',
            'purpose' => 'required|string|max:160',
            'phone' => 'nullable|string|max:40',
            'badge_number' => 'nullable|string|max:40',
            'host_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
        ]);

        return response()->json($this->safety->signIn($data, $request->user()), 201);
    }

    public function signOutVisitor(Request $request, Visitor $visitor)
    {
        return $this->safety->signOut($visitor, $request->user());
    }

    public function incidents(Request $request)
    {
        return $this->safety->incidents($request->user());
    }

    public function storeIncident(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(SafetyIncident::TYPES)],
            'severity' => 'required|integer|min:1|max:4',
            'occurred_at' => 'required|date',
            'description' => 'required|string|max:4000',
            'authority_notified_at' => 'nullable|date',
            'actions_taken' => 'nullable|string|max:4000',
            'status' => ['sometimes', Rule::in(SafetyIncident::STATUSES)],
        ]);

        $incident = $this->safety->storeIncident($data, $request->user());

        return response()->json(
            $this->safety->incidentPayload($incident->load('reportedBy:id,name'), $request->user()->can('safety.safeguarding')),
            201,
        );
    }

    public function checks()
    {
        return $this->safety->checks();
    }

    public function storeCheck(Request $request)
    {
        $data = $request->validate([
            'staff_id' => ['required', 'integer', new TenantExists('staff')],
            'type' => ['required', Rule::in(SafeguardingCheck::TYPES)],
            'checked_on' => 'nullable|date',
            'expires_on' => 'nullable|date|after:checked_on',
            'notes' => 'nullable|string|max:1000',
        ]);

        return response()->json($this->safety->storeCheck($data, $request->user()), 201);
    }

    private function validatedPlan(Request $request): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(EmergencyPlan::TYPES)],
            'title' => 'required|string|max:120',
            'version' => 'sometimes|integer|min:1',
            'approved_on' => 'nullable|date',
            'reviewed_on' => 'nullable|date|after_or_equal:approved_on',
            'notes' => 'nullable|string|max:4000',
        ]);
    }
}
