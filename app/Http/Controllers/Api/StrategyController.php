<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StrategicGoal;
use App\Models\StrategicPlan;
use App\Rules\TenantExists;
use App\Services\ImprovementPlanService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StrategyController extends Controller
{
    public function __construct(private readonly ImprovementPlanService $strategy) {}

    public function index()
    {
        return ['items' => $this->strategy->plans()];
    }

    public function show(StrategicPlan $plan)
    {
        return $this->strategy->planPayload($plan);
    }

    public function store(Request $request)
    {
        $plan = $this->strategy->createPlan($request->validate($this->planRules(true)), $request->user());

        return response()->json($this->strategy->planPayload($plan), 201);
    }

    public function update(Request $request, StrategicPlan $plan)
    {
        $plan = $this->strategy->updatePlan($plan, $request->validate($this->planRules(false)), $request->user());

        return $this->strategy->planPayload($plan->fresh());
    }

    public function approve(Request $request, StrategicPlan $plan)
    {
        $data = $request->validate([
            'approved_on' => 'nullable|date',
            'board_approval_document_id' => ['nullable', 'integer', new TenantExists('documents')],
        ]);

        return $this->strategy->planPayload($this->strategy->approve($plan, $data, $request->user()));
    }

    public function newVersion(Request $request, StrategicPlan $plan)
    {
        $copy = $this->strategy->newVersion($plan, $request->user());

        return response()->json($this->strategy->planPayload($copy), 201);
    }

    public function storeGoal(Request $request, StrategicPlan $plan)
    {
        $goal = $this->strategy->addGoal($plan, $request->validate($this->goalRules(true)), $request->user());

        return response()->json($this->strategy->goalPayload($goal), 201);
    }

    public function updateGoal(Request $request, StrategicGoal $goal)
    {
        $goal = $this->strategy->updateGoal($goal, $request->validate($this->goalRules(false)), $request->user());

        return $this->strategy->goalPayload($goal->fresh());
    }

    public function storeProgress(Request $request, StrategicGoal $goal)
    {
        $data = $request->validate([
            'period' => 'required|string|max:20',
            'term_id' => ['nullable', 'integer', new TenantExists('terms')],
            'value' => 'required|numeric',
            'note' => 'nullable|string|max:2000',
            'recorded_on' => 'nullable|date',
        ]);

        $progress = $this->strategy->recordProgress($goal, $data, $request->user());

        return response()->json($this->strategy->goalPayload($goal->fresh()), 201);
    }

    public function review(Request $request, StrategicPlan $plan)
    {
        $data = $request->validate(['period' => 'nullable|string|max:20']);

        return $this->strategy->review($plan, $data['period'] ?? null);
    }

    public function metrics(Request $request)
    {
        $termId = $request->filled('term_id') ? $request->integer('term_id') : null;

        return [
            'items' => $this->strategy->metrics($termId),
            'term_id' => $termId ?: $this->strategy->currentTermId(),
        ];
    }

    private function planRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:120'],
            'period_start' => [$presence, 'date'],
            'period_end' => [$presence, 'date', 'after:period_start'],
            'mission' => 'nullable|string|max:2000',
            'vision' => 'nullable|string|max:2000',
            'values' => 'nullable|array',
            'values.*' => 'string|max:80',
            'board_approval_document_id' => ['nullable', 'integer', new TenantExists('documents')],
        ];
    }

    private function goalRules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'title' => [$presence, 'string', 'max:160'],
            'metric' => [$presence, Rule::in(array_keys(ImprovementPlanService::METRICS))],
            'baseline' => 'nullable|numeric',
            'target' => [$presence, 'numeric'],
            'owner_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
            'due_on' => 'nullable|date',
        ];
    }
}
