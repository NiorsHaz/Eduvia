<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ComplianceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ComplianceController extends Controller
{
    public function __construct(private readonly ComplianceService $compliance) {}

    public function calendar()
    {
        return $this->compliance->calendar();
    }

    /**
     * The consent register: one row per child and purpose, with names resolved
     * for the screen. Writes go through the consents reference resource.
     */
    public function consents(Request $request)
    {
        $tenantId = app(TenantContext::class)->id();

        $items = DB::table('consents as c')
            ->join('students as s', 's.id', '=', 'c.student_id')
            ->leftJoin('guardians as g', 'g.id', '=', 'c.granted_by_guardian_id')
            ->where('c.school_id', $tenantId)
            ->where('s.school_id', $tenantId)
            ->where(function ($q) use ($tenantId) {
                $q->whereNull('g.id')->orWhere('g.school_id', $tenantId);
            })
            ->when($request->filled('purpose'), fn ($q) => $q->where('c.purpose', $request->input('purpose')))
            ->orderByDesc('c.granted_at')
            ->orderByDesc('c.id')
            ->get([
                'c.id', 'c.student_id', 'c.purpose', 'c.granted_by_guardian_id', 'c.granted_at', 'c.withdrawn_at',
                's.student_number', 's.first_name', 's.last_name',
                'g.first_name as guardian_first_name', 'g.last_name as guardian_last_name',
            ])
            ->map(fn ($row) => [
                'id' => $row->id,
                'student_id' => $row->student_id,
                'student_name' => trim($row->first_name.' '.$row->last_name),
                'student_number' => $row->student_number,
                'purpose' => $row->purpose,
                'granted_by_guardian_id' => $row->granted_by_guardian_id,
                'guardian_name' => trim(($row->guardian_first_name ?? '').' '.($row->guardian_last_name ?? '')),
                'granted_at' => $row->granted_at,
                'withdrawn_at' => $row->withdrawn_at,
                'withdrawn' => $row->withdrawn_at !== null,
            ]);

        return [
            'items' => $items,
            'granted' => $items->where('withdrawn', false)->count(),
            'withdrawn' => $items->where('withdrawn', true)->count(),
        ];
    }
}
