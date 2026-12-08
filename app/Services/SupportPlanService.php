<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\Staff;
use App\Models\SupportPlan;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class SupportPlanService
{
    /**
     * Plans hold notes about children: the audit trail records that a plan was
     * written, never the note itself.
     */
    public function createPlan(array $data, User $actor): SupportPlan
    {
        $plan = SupportPlan::create($data + ['created_by' => $actor->id]);

        activity('support')
            ->performedOn($plan)
            ->withProperties(['student_id' => $plan->student_id, 'type' => $plan->type])
            ->log('support_plan.created');

        return $plan;
    }

    public function updatePlan(SupportPlan $plan, array $data, User $actor): SupportPlan
    {
        $plan->fill($data)->save();

        activity('support')
            ->performedOn($plan)
            ->withProperties(['fields' => array_keys($data), 'engaged_by' => $actor->id])
            ->log('support_plan.updated');

        return $plan;
    }

    /**
     * Accommodations only, for the roll-call and grade sheets. Confidential
     * plan content is deliberately not reachable from here: a teacher needs to
     * know an assessment allows extra time, not why.
     *
     * @param  array<int, int>  $studentIds
     * @return array<int, array<int, array{type: string, applies_to: string}>>
     */
    public function accommodations(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $tenantId = app(TenantContext::class)->id();

        $rows = DB::table('support_accommodations as a')
            ->join('support_plans as p', 'p.id', '=', 'a.support_plan_id')
            ->where('a.school_id', $tenantId)
            ->where('p.school_id', $tenantId)
            ->where('p.status', 'active')
            ->whereIn('p.student_id', $studentIds)
            ->distinct()
            ->get(['p.student_id', 'a.type', 'a.applies_to']);

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->student_id][] = ['type' => $row->type, 'applies_to' => $row->applies_to];
        }

        return $map;
    }

    public function hasActiveAccommodations(int $studentId): bool
    {
        $tenantId = app(TenantContext::class)->id();

        return DB::table('support_accommodations as a')
            ->join('support_plans as p', 'p.id', '=', 'a.support_plan_id')
            ->where('a.school_id', $tenantId)
            ->where('p.school_id', $tenantId)
            ->where('p.student_id', $studentId)
            ->where('p.status', 'active')
            ->exists();
    }

    /**
     * Reviews falling due inside the window, oldest first — the reminder list
     * the student-services screen and the dashboard tile both read.
     */
    public function reviewsDue(int $days = 14): array
    {
        $plans = SupportPlan::with([
            'student:id,first_name,last_name,student_number',
            'owner:id,first_name,last_name',
        ])
            ->whereIn('status', ['active', 'under_review'])
            ->whereNotNull('review_on')
            ->whereBetween('review_on', [today()->toDateString(), today()->addDays($days)->toDateString()])
            ->orderBy('review_on')
            ->get();

        return [
            'days' => $days,
            'count' => $plans->count(),
            'items' => $plans->map(fn (SupportPlan $plan) => [
                'id' => $plan->id,
                'student_id' => $plan->student_id,
                'student_name' => trim(($plan->student?->first_name ?? '').' '.($plan->student?->last_name ?? '')),
                'student_number' => $plan->student?->student_number,
                'type' => $plan->type,
                'status' => $plan->status,
                'review_on' => $plan->review_on?->toDateString(),
                'owner' => trim(($plan->owner?->first_name ?? '').' '.($plan->owner?->last_name ?? '')),
            ])->values(),
        ];
    }

    /** Counts for the dashboard tile; absent, not zeroed, without support.view. */
    public function summary(): array
    {
        return [
            'active_plans' => SupportPlan::where('status', 'active')->count(),
            'reviews_due' => SupportPlan::whereIn('status', ['active', 'under_review'])
                ->whereNotNull('review_on')
                ->whereDate('review_on', '<=', today()->addDays(14)->toDateString())
                ->count(),
            'referrals_open' => Referral::whereIn('status', ['open', 'in_progress'])->count(),
            'sessions_this_month' => DB::table('counselling_sessions')
                ->where('school_id', app(TenantContext::class)->id())
                ->whereBetween('held_at', [today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString()])
                ->count(),
        ];
    }

    /** Closing a referral without an outcome is the gap the register exists to catch. */
    public function closeReferral(Referral $referral, array $data, User $actor): Referral
    {
        $referral->forceFill([
            'status' => $data['status'] ?? 'closed',
            'outcome' => $data['outcome'],
            'closed_on' => $data['closed_on'] ?? today()->toDateString(),
        ])->save();

        activity('support')
            ->performedOn($referral)
            ->withProperties(['status' => $referral->status, 'service' => $referral->service])
            ->log('referral.updated');

        return $referral;
    }

    public function staffOptions(): array
    {
        return Staff::query()
            ->where('employment_status', 'active')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name'])
            ->map(fn (Staff $staff) => [
                'id' => $staff->id,
                'name' => trim($staff->first_name.' '.$staff->last_name),
            ])
            ->all();
    }
}
