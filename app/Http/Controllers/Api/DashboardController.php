<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\AnnualResult;
use App\Models\Assessment;
use App\Models\AttendanceRecord;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Policy;
use App\Models\Staff;
use App\Models\Student;
use App\Services\DisciplineService;
use App\Services\FacilityService;
use App\Services\NotificationService;
use App\Services\SupportPlanService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(
        private readonly SupportPlanService $support,
        private readonly DisciplineService $discipline,
        private readonly FacilityService $facilities,
        private readonly NotificationService $notifications,
    ) {}

    public function index(Request $request)
    {
        $year = AcademicYear::current() ?? AcademicYear::orderByDesc('start_date')->first();
        $term = $year?->terms()->where('data_entry_open', true)->first() ?? $year?->terms()->first();
        $yearId = $year?->id;
        $tenantId = app(TenantContext::class)->id();

        $students = Student::where('status', 'enrolled')->count();
        $classes = $yearId ? Classroom::where('academic_year_id', $yearId)->count() : 0;
        $staff = Staff::where('employment_status', 'active')->count();

        $attendanceToday = AttendanceRecord::query()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.session_id')
            ->whereDate('attendance_sessions.session_date', today())
            ->selectRaw('attendance_records.status, count(*) as total')
            ->groupBy('attendance_records.status')
            ->pluck('total', 'status');

        // School money is finance-only: staff without finance.view get no totals at all.
        $canViewFinance = (bool) $request->user()?->can('finance.view');

        $finance = ($yearId && $canViewFinance) ? [
            'billed' => (int) DB::table('charges')->where('school_id', $tenantId)->where('academic_year_id', $yearId)->where('status', 'open')->sum('amount'),
            'collected' => (int) Payment::where('academic_year_id', $yearId)->where('status', 'verified')->sum('amount'),
            'collected_this_month' => (int) Payment::where('academic_year_id', $yearId)->where('status', 'verified')
                ->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])->sum('amount'),
            'pending_verification' => Payment::where('status', 'pending')->count(),
        ] : null;

        if ($finance) {
            $finance['outstanding'] = (int) DB::table('charges as c')
                ->where('c.school_id', $tenantId)
                ->where('c.academic_year_id', $yearId)
                ->where('c.status', 'open')
                ->selectRaw('(c.amount
                    + COALESCE((SELECT SUM(a.amount) FROM charge_adjustments a WHERE a.charge_id = c.id AND a.status = \'approved\' AND a.school_id = c.school_id), 0)
                    - COALESCE((SELECT SUM(pa.amount) FROM payment_allocations pa WHERE pa.charge_id = c.id AND pa.school_id = c.school_id), 0)) as due')
                ->get()->sum('due');
        }

        $pendingValidation = Assessment::whereIn('status', ['open', 'submitted'])
            ->when($term, fn ($q) => $q->where('term_id', $term->id))->count();

        $needsSupport = $term
            ? DB::table('term_results')->where('school_id', $tenantId)->where('term_id', $term->id)->where('needs_support', true)->count()
            : 0;

        $pendingPromotions = $yearId
            ? AnnualResult::whereIn('decision', ['pending', 'council_review'])->whereNull('decided_at')->count()
            : 0;

        // Compliance is its own permission: the tile is absent, not zeroed, for staff
        // who cannot open the calendar.
        $compliance = $request->user()?->can('compliance.view') ? [
            'overdue' => DB::table('compliance_items')->where('school_id', $tenantId)->where('status', '!=', 'done')
                ->whereDate('due_on', '<', today())->count(),
            'due_soon' => DB::table('compliance_items')->where('school_id', $tenantId)->where('status', '!=', 'done')
                ->whereBetween('due_on', [today()->toDateString(), today()->addDays(30)->toDateString()])->count(),
            'insurance_expiring' => DB::table('insurance_policies')->where('school_id', $tenantId)->where('is_active', true)
                ->whereDate('expires_on', '<=', today()->addDays(30)->toDateString())->count(),
            'policy_reviews_due' => Policy::where('status', 'active')->whereNotNull('review_due_on')
                ->whereDate('review_due_on', '<=', today()->addDays(30)->toDateString())->count(),
        ] : null;

        // Support plan reviews are confidential work: no summary without support.view.
        $support = $request->user()?->can('support.view') ? $this->support->summary() : null;

        // Discipline is its own permission: no counts at all without discipline.view.
        $discipline = $request->user()?->can('discipline.view') ? $this->discipline->summaryCounts() : null;

        // Works are facilities-only; another department's backlog is not theirs to see.
        $facilities = $request->user()?->can('facilities.view') ? $this->facilities->summaryCounts() : null;

        // What the school could not deliver is a communications-only figure.
        $comms = $request->user()?->can('comms.view') ? $this->notifications->summaryCounts() : null;

        $recent = ActivityLog::with('causer')
            ->latest()->limit(8)->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'description' => $a->description,
                'causer' => $a->causer?->name,
                'at' => $a->created_at?->diffForHumans(),
            ]);

        $enrollmentTrend = $yearId ? Enrollment::query()
            ->join('classes', 'classes.id', '=', 'enrollments.class_id')
            ->join('levels', 'levels.id', '=', 'classes.level_id')
            ->where('enrollments.academic_year_id', $yearId)
            ->whereNull('enrollments.end_date')
            ->selectRaw('levels.name as level, count(*) as total')
            ->groupBy('levels.name')->orderBy('levels.name')->get() : [];

        return [
            'year' => $year?->only(['id', 'name', 'start_date', 'end_date', 'is_current']),
            'term' => $term?->only(['id', 'name', 'sequence']),
            'counts' => compact('students', 'classes', 'staff'),
            'attendance_today' => $attendanceToday,
            'finance' => $finance,
            'pending_validation' => $pendingValidation,
            'needs_support' => $needsSupport,
            'pending_promotions' => $pendingPromotions,
            'compliance' => $compliance,
            'support' => $support,
            'discipline' => $discipline,
            'facilities' => $facilities,
            'comms' => $comms,
            'recent_activity' => $recent,
            'enrollment_by_level' => $enrollmentTrend,
        ];
    }
}
