<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Policy;
use App\Rules\TenantExists;
use App\Services\ComplianceService;
use Illuminate\Http\Request;

class PolicyController extends Controller
{
    public function __construct(private readonly ComplianceService $compliance) {}

    public function index(Request $request)
    {
        $policies = Policy::query()->with('owner:id,first_name,last_name')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->input('category')))
            ->when($request->filled('q'), fn ($q) => $q->where('title', 'like', '%'.$request->string('q').'%'))
            ->orderBy('title')
            ->paginate(50);

        return $policies->through(fn (Policy $policy) => $this->payload($policy));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $policy = Policy::create($data);

        activity('compliance')
            ->performedOn($policy)
            ->withProperties(['title' => $policy->title, 'category' => $policy->category])
            ->log('policy.created');

        return response()->json($this->payload($policy->load('owner')), 201);
    }

    public function show(Policy $policy)
    {
        $policy->load(['owner:id,first_name,last_name', 'versions.approver:id,name']);

        return [
            ...$this->payload($policy),
            'versions' => $policy->versions->map(fn ($version) => [
                'id' => $version->id,
                'version' => $version->version,
                'summary' => $version->summary,
                'approved_on' => $version->approved_on?->toDateString(),
                'approved_by' => $version->approver?->name,
            ]),
        ];
    }

    public function update(Request $request, Policy $policy)
    {
        $data = $this->validated($request);

        $policy->update($data);

        activity('compliance')
            ->performedOn($policy)
            ->withProperties(['fields' => array_keys($data)])
            ->log('policy.updated');

        return $this->payload($policy->fresh('owner'));
    }

    /**
     * Approving a version never rewrites history: v1 stays downloadable
     * while the policy moves on to v2.
     */
    public function storeVersion(Request $request, Policy $policy)
    {
        $data = $request->validate([
            'summary' => 'nullable|string|max:2000',
            'approved_on' => 'nullable|date',
            'review_due_on' => 'nullable|date',
        ]);

        $version = $this->compliance->approveVersion($policy, $data, $request->user());

        return response()->json([
            'policy' => $this->payload($policy->fresh('owner')),
            'version' => [
                'id' => $version->id,
                'version' => $version->version,
                'approved_on' => $version->approved_on?->toDateString(),
            ],
        ], 201);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => 'sometimes|required|string|max:180',
            'category' => 'sometimes|required|in:governance,academic,finance,hr,safety,data',
            'owner_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
            'review_due_on' => 'nullable|date',
            'status' => 'sometimes|in:draft,active,under_review,archived',
        ]);
    }

    private function payload(Policy $policy): array
    {
        return [
            'id' => $policy->id,
            'title' => $policy->title,
            'category' => $policy->category,
            'status' => $policy->status,
            'owner_staff_id' => $policy->owner_staff_id,
            'owner_name' => $policy->owner?->full_name,
            'approved_on' => $policy->approved_on?->toDateString(),
            'review_due_on' => $policy->review_due_on?->toDateString(),
            'review_overdue' => $policy->isReviewDue(),
            'review_due_soon' => $policy->isReviewDue(30),
            'current_version' => $policy->current_version,
        ];
    }
}
