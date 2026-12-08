<?php

namespace App\Services;

use App\Models\Policy;
use App\Models\PolicyVersion;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class ComplianceService
{
    /**
     * Approve a new version: the previous one stays in the history untouched,
     * the policy moves to that version and becomes active.
     */
    public function approveVersion(Policy $policy, array $data, User $actor): PolicyVersion
    {
        return DB::transaction(function () use ($policy, $data, $actor) {
            $approvedOn = $data['approved_on'] ?? today()->toDateString();
            $version = ((int) $policy->versions()->max('version')) + 1;

            $created = $policy->versions()->create([
                'version' => $version,
                'summary' => $data['summary'] ?? null,
                'approved_by' => $actor->id,
                'approved_on' => $approvedOn,
            ]);

            $policy->forceFill([
                'current_version' => $version,
                'approved_on' => $approvedOn,
                'status' => 'active',
                'review_due_on' => $data['review_due_on'] ?? $policy->review_due_on?->toDateString(),
            ])->save();

            activity('compliance')
                ->performedOn($policy)
                ->withProperties(['version' => $version, 'review_due_on' => $policy->review_due_on?->toDateString()])
                ->log('policy.version_approved');

            return $created;
        });
    }

    /**
     * Compliance items by due date, each flagged as overdue or due within the
     * lookahead window, plus the counts the dashboard tile needs.
     */
    public function calendar(int $daysAhead = 30): array
    {
        $today = today()->toDateString();
        $horizon = today()->addDays($daysAhead)->toDateString();

        $tenantId = app(TenantContext::class)->id();

        $items = DB::table('compliance_items as i')
            ->leftJoin('staff as s', 's.id', '=', 'i.owner_staff_id')
            ->where('i.school_id', $tenantId)
            ->where(function ($q) use ($tenantId) {
                $q->whereNull('s.id')->orWhere('s.school_id', $tenantId);
            })
            ->orderBy('i.due_on')
            ->orderBy('i.id')
            ->get(['i.id', 'i.title', 'i.authority', 'i.due_on', 'i.recurrence', 'i.owner_staff_id', 'i.status', 'i.completed_on', 'i.notes', 's.first_name as owner_first_name', 's.last_name as owner_last_name'])
            ->map(function ($item) use ($today, $horizon) {
                $open = $item->status !== 'done';

                return [
                    'id' => $item->id,
                    'title' => $item->title,
                    'authority' => $item->authority,
                    'due_on' => $item->due_on,
                    'recurrence' => $item->recurrence,
                    'owner_staff_id' => $item->owner_staff_id,
                    'owner' => trim(($item->owner_first_name ?? '').' '.($item->owner_last_name ?? '')),
                    'status' => $item->status,
                    'completed_on' => $item->completed_on,
                    'notes' => $item->notes,
                    'overdue' => $open && $item->due_on < $today,
                    'due_soon' => $open && $item->due_on >= $today && $item->due_on <= $horizon,
                ];
            });

        return [
            'items' => $items,
            'overdue' => $items->where('overdue', true)->count(),
            'due_soon' => $items->where('due_soon', true)->count(),
            'insurance_expiring' => DB::table('insurance_policies')
                ->where('school_id', app(TenantContext::class)->id())
                ->where('is_active', true)
                ->whereDate('expires_on', '<=', $horizon)
                ->count(),
        ];
    }
}
