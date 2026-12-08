<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\FacilityInspection;
use App\Models\MaintenanceTask;
use App\Models\WorkOrder;
use App\Rules\TenantExists;
use App\Services\FacilityService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FacilityController extends Controller
{
    public function __construct(private readonly FacilityService $facilities) {}

    public function workOrders()
    {
        return $this->facilities->workOrders();
    }

    public function storeWorkOrder(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:160',
            'category' => ['required', Rule::in(WorkOrder::CATEGORIES)],
            'priority' => ['sometimes', Rule::in(WorkOrder::PRIORITIES)],
            'room_id' => ['nullable', 'integer', new TenantExists('rooms')],
            'building_id' => ['nullable', 'integer', new TenantExists('buildings')],
            'description' => 'nullable|string|max:4000',
            'assigned_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
            'due_on' => 'nullable|date',
            'cost_amount' => 'nullable|integer|min:0',
        ]);

        $order = $this->facilities->storeWorkOrder($data, $request->user());

        return response()->json($this->facilities->workOrderPayload($order->load(['room:id,name', 'building:id,name', 'assignedStaff:id,first_name,last_name', 'reportedBy:id,name'])), 201);
    }

    /** One step forward: assigned, in_progress, done or verified. */
    public function transitionWorkOrder(Request $request, WorkOrder $order)
    {
        $data = $request->validate([
            'to' => ['required', Rule::in(WorkOrder::STATUSES)],
            'assigned_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
            'priority' => ['sometimes', Rule::in(WorkOrder::PRIORITIES)],
            'due_on' => 'nullable|date',
            'cost_amount' => 'nullable|integer|min:0',
            'completion_note' => 'nullable|string|max:4000',
            'verification_note' => 'nullable|string|max:4000',
        ]);

        $order = $this->facilities->transition($order, $data, $request->user());

        return $this->facilities->workOrderPayload($order->load(['room:id,name', 'building:id,name', 'assignedStaff:id,first_name,last_name', 'reportedBy:id,name']));
    }

    public function utilisation()
    {
        return $this->facilities->utilisation();
    }

    public function maintenance()
    {
        return $this->facilities->maintenance();
    }

    public function storeMaintenance(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:160',
            'asset_type' => ['required', Rule::in(MaintenanceTask::ASSET_TYPES)],
            'asset_ref' => 'nullable|string|max:80',
            'room_id' => ['nullable', 'integer', new TenantExists('rooms')],
            'frequency' => ['required', Rule::in(MaintenanceTask::FREQUENCIES)],
            'next_due_on' => 'required|date',
            'assigned_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
            'is_active' => 'sometimes|boolean',
            'notes' => 'nullable|string|max:2000',
        ]);

        return response()->json($this->facilities->storeMaintenance($data, $request->user()), 201);
    }

    public function updateMaintenance(Request $request, MaintenanceTask $task)
    {
        $data = $request->validate([
            'title' => 'sometimes|string|max:160',
            'asset_type' => ['sometimes', Rule::in(MaintenanceTask::ASSET_TYPES)],
            'asset_ref' => 'nullable|string|max:80',
            'room_id' => ['nullable', 'integer', new TenantExists('rooms')],
            'frequency' => ['sometimes', Rule::in(MaintenanceTask::FREQUENCIES)],
            'next_due_on' => 'sometimes|date',
            'assigned_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
            'is_active' => 'sometimes|boolean',
            'notes' => 'nullable|string|max:2000',
        ]);

        return $this->facilities->updateMaintenance($task, $data, $request->user());
    }

    public function inspections()
    {
        return $this->facilities->inspections();
    }

    public function storeInspection(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(FacilityInspection::TYPES)],
            'authority' => 'nullable|string|max:160',
            'inspected_on' => 'required|date',
            'findings' => 'nullable|string|max:4000',
            'next_due_on' => 'nullable|date|after_or_equal:inspected_on',
        ]);

        return response()->json($this->facilities->storeInspection($data, $request->user()), 201);
    }

    public function assets()
    {
        return $this->facilities->assets();
    }

    public function storeAsset(Request $request)
    {
        $data = $request->validate($this->assetRules($request));

        return response()->json($this->facilities->storeAsset($data, $request->user()), 201);
    }

    public function updateAsset(Request $request, Asset $asset)
    {
        $data = $request->validate($this->assetRules($request, $asset->id));

        return $this->facilities->updateAsset($asset, $data, $request->user());
    }

    private function assetRules(Request $request, ?int $id = null): array
    {
        return [
            'tag' => ['required', 'string', 'max:60', Rule::unique('assets', 'tag')->ignore($id)],
            'name' => 'required|string|max:120',
            'category' => ['required', Rule::in(Asset::CATEGORIES)],
            'room_id' => ['nullable', 'integer', new TenantExists('rooms')],
            'assigned_to_staff_id' => ['nullable', 'integer', new TenantExists('staff')],
            'purchase_on' => 'nullable|date',
            'warranty_until' => 'nullable|date|after_or_equal:purchase_on',
            'status' => ['sometimes', Rule::in(Asset::STATUSES)],
            'value_amount' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:2000',
        ];
    }
}
