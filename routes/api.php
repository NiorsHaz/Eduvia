<?php

use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChargeController;
use App\Http\Controllers\Api\ClassroomController;
use App\Http\Controllers\Api\CommunicationController;
use App\Http\Controllers\Api\ComplianceController;
use App\Http\Controllers\Api\ConferenceController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DisciplineController;
use App\Http\Controllers\Api\EquityController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\FacilityController;
use App\Http\Controllers\Api\FeeController;
use App\Http\Controllers\Api\FinanceReportController;
use App\Http\Controllers\Api\GradebookController;
use App\Http\Controllers\Api\GuardianController;
use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PlatformController;
use App\Http\Controllers\Api\PolicyController;
use App\Http\Controllers\Api\PortalController;
use App\Http\Controllers\Api\ReferenceController;
use App\Http\Controllers\Api\ResultsController;
use App\Http\Controllers\Api\SafetyController;
use App\Http\Controllers\Api\SchoolProfileController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\StrategyController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\SupportController;
use App\Http\Controllers\Api\TimetableController;
use App\Http\Controllers\Api\UserController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePasswordIsCurrent;
use App\Http\Middleware\EnsureSchoolAccess;
use App\Http\Middleware\ResolveSchool;
use App\Models\FeeGenerationRun;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('platform/login', [PlatformController::class, 'login'])->middleware('throttle:5,1');
    Route::prefix('platform')->middleware(['auth:sanctum', 'platform.admin'])->group(function () {
        Route::get('schools', [PlatformController::class, 'schools']);
        Route::put('schools/{school}', [PlatformController::class, 'updateSchool']);
        Route::put('schools/{school}/modules/{module}', [PlatformController::class, 'toggleModule']);
        Route::get('audit-logs', [PlatformController::class, 'auditLogs']);
    });
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:20,1');

    // Name and logo for the signed-out login screen — never the full profile.
    Route::get('school-profile/public', [SchoolProfileController::class, 'publicIdentity'])->middleware('throttle:60,1');

    Route::middleware([
        'auth:sanctum',
        ResolveSchool::class,        // binds the request to one school
        EnsureSchoolAccess::class,   // membership + school status
        EnsureAccountIsActive::class,
        EnsurePasswordIsCurrent::class,
        SubstituteBindings::class,   // only now may an id be loaded
    ])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/password', [AuthController::class, 'changePassword']);
        Route::put('auth/locale', [AuthController::class, 'updateLocale']);

        Route::get('dashboard', [DashboardController::class, 'index'])->middleware(['permission:dashboard.view', 'module:core']);

        // ---- Reference data (permission checked per resource) ----------
        Route::get('reference/{resource}', [ReferenceController::class, 'index']);
        Route::post('reference/{resource}', [ReferenceController::class, 'store']);
        Route::match(['put', 'patch'], 'reference/{resource}/{id}', [ReferenceController::class, 'update']);
        Route::delete('reference/{resource}/{id}', [ReferenceController::class, 'destroy']);

        // ---- Students ---------------------------------------------------
        Route::middleware(['permission:students.view', 'module:people'])->group(function () {
            Route::get('students', [StudentController::class, 'index']);
            Route::get('students/{student}', [StudentController::class, 'show']);
        });
        Route::middleware(['permission:students.manage', 'module:people'])->group(function () {
            Route::post('students', [StudentController::class, 'store']);
            Route::put('students/{student}', [StudentController::class, 'update']);
            Route::delete('students/{student}', [StudentController::class, 'destroy']);
            Route::post('students/{student}/enroll', [StudentController::class, 'enroll']);
            Route::post('students/import', [StudentController::class, 'import']);
        });
        Route::post('students/{student}/health', [StudentController::class, 'health'])->middleware(['permission:students.medical', 'module:people']);

        // ---- Guardians ---------------------------------------------------
        Route::middleware(['permission:guardians.view', 'module:people'])->group(function () {
            Route::get('guardians', [GuardianController::class, 'index']);
            Route::get('guardians/{guardian}', [GuardianController::class, 'show']);
        });
        Route::middleware(['permission:guardians.manage', 'module:people'])->group(function () {
            Route::post('guardians', [GuardianController::class, 'store']);
            Route::put('guardians/{guardian}', [GuardianController::class, 'update']);
            Route::delete('guardians/{guardian}', [GuardianController::class, 'destroy']);
            Route::post('students/{student}/guardians', [GuardianController::class, 'link']);
            Route::post('guardian-links/{link}/verify', [GuardianController::class, 'verify']);
            Route::post('guardian-links/{link}/revoke', [GuardianController::class, 'revoke']);
        });

        // ---- Academic structure / classes -------------------------------
        Route::middleware(['permission:academics.view', 'module:academics'])->group(function () {
            Route::get('classes', [ClassroomController::class, 'index']);
            Route::get('classes/{classroom}', [ClassroomController::class, 'show']);
            Route::get('classes/{classroom}/roster', [ClassroomController::class, 'roster']);
        });
        Route::middleware(['permission:academics.manage', 'module:academics'])->group(function () {
            Route::post('classes/{classroom}/subjects', [ClassroomController::class, 'assignSubject']);
            Route::delete('class-subject-teachers/{assignment}', [ClassroomController::class, 'unassignSubject']);
        });

        // ---- Staff directory and login accounts ---------------------------
        Route::get('staff', [StaffController::class, 'index'])->middleware(['permission:staff.view', 'module:people']);

        // ---- Timetable ---------------------------------------------------
        Route::middleware(['permission:timetable.view', 'module:academics'])->group(function () {
            Route::get('timetable', [TimetableController::class, 'index']);
            Route::get('timetable/{entry}/exceptions', [TimetableController::class, 'exceptions']);
        });
        Route::middleware(['permission:timetable.manage', 'module:academics'])->group(function () {
            Route::post('timetable', [TimetableController::class, 'store']);
            Route::put('timetable/{entry}', [TimetableController::class, 'update']);
            Route::delete('timetable/{entry}', [TimetableController::class, 'destroy']);
            Route::post('timetable/{entry}/exceptions', [TimetableController::class, 'storeException']);
        });

        // ---- Attendance --------------------------------------------------
        Route::middleware(['permission:attendance.view', 'module:attendance'])->group(function () {
            Route::get('attendance', [AttendanceController::class, 'index']);
            Route::get('attendance/roster', [AttendanceController::class, 'roster']);
            Route::get('attendance/{session}', [AttendanceController::class, 'show']);
            Route::get('attendance-justifications', [AttendanceController::class, 'justifications']);
        });
        Route::middleware(['permission:attendance.manage', 'module:attendance'])->group(function () {
            Route::post('attendance', [AttendanceController::class, 'store']);
            Route::put('attendance-records/{record}', [AttendanceController::class, 'updateRecord']);
            Route::post('attendance-justifications', [AttendanceController::class, 'storeJustification']);
            Route::post('attendance-justifications/{justification}/review', [AttendanceController::class, 'reviewJustification']);
        });

        // ---- Gradebook ---------------------------------------------------
        Route::middleware(['permission:grading.view', 'module:academics'])->group(function () {
            Route::get('assessments', [GradebookController::class, 'index']);
            Route::get('assessments/{assessment}', [GradebookController::class, 'show']);
            Route::get('gradebook/missing', [GradebookController::class, 'missing']);
            Route::get('gradebook/stats', [GradebookController::class, 'stats']);
            Route::get('gradebook/events', [GradebookController::class, 'events']);
        });
        Route::middleware(['permission:grading.entry', 'module:academics'])->group(function () {
            Route::post('assessments', [GradebookController::class, 'store']);
            Route::put('assessments/{assessment}', [GradebookController::class, 'update']);
            Route::delete('assessments/{assessment}', [GradebookController::class, 'destroy']);
            Route::post('assessments/{assessment}/grades', [GradebookController::class, 'saveGrades']);
        });
        Route::post('gradebook/workflow', [GradebookController::class, 'workflow'])->middleware(['permission:grading.validate', 'module:academics']);

        // ---- Results, promotions, report cards ---------------------------
        Route::middleware(['permission:results.view', 'module:academics'])->group(function () {
            Route::get('results/term', [ResultsController::class, 'termResults']);
            Route::get('results/subjects', [ResultsController::class, 'subjectResults']);
            Route::get('results/annual', [ResultsController::class, 'annual']);
            Route::get('results/support', [ResultsController::class, 'support']);
            Route::get('results/rules', [ResultsController::class, 'rules']);
            Route::get('report-cards', [ResultsController::class, 'reportCards']);
            Route::get('report-cards/{reportCard}', [ResultsController::class, 'showReportCard']);
        });
        Route::middleware(['permission:results.manage', 'module:academics'])->group(function () {
            Route::post('results/compute-term', [ResultsController::class, 'computeTerm']);
            Route::post('results/compute-annual', [ResultsController::class, 'computeAnnual']);
            Route::post('results/promotion-preview', [ResultsController::class, 'promotePreview']);
            Route::post('results/{annualResult}/confirm', [ResultsController::class, 'confirmDecision']);
            Route::post('students/{student}/report-card', [ResultsController::class, 'buildReportCard']);
            Route::post('report-cards/build-class', [ResultsController::class, 'buildClassReportCards']);
            Route::post('report-cards/{reportCard}/publish', [ResultsController::class, 'publishReportCard']);
        });

        // ---- Settings and configurable rules -----------------------------
        Route::middleware(['permission:settings.view', 'module:settings'])->group(function () {
            Route::get('school-profile', [SchoolProfileController::class, 'show']);
            Route::get('settings', [SettingsController::class, 'registry']);
            Route::get('settings/modules', [ModuleController::class, 'index'])->middleware('permission:settings.view');
            Route::put('settings/modules/{module}', [ModuleController::class, 'update'])->middleware('permission:settings.manage');
            Route::get('grading-policies', [SettingsController::class, 'policies']);
            Route::get('grading-policies/{policy}', [SettingsController::class, 'showPolicy']);
            Route::get('grading-policies/{policy}/subject-rules', [SettingsController::class, 'subjectRules']);
            Route::get('grading-policies/{policy}/promotion-rules', [SettingsController::class, 'promotionRules']);
            Route::get('rule-metrics', [SettingsController::class, 'metrics']);
        });
        Route::middleware(['permission:settings.manage', 'module:settings'])->group(function () {
            Route::put('school-profile', [SchoolProfileController::class, 'update']);
            Route::put('settings', [SettingsController::class, 'updateSetting']);
            Route::post('grading-policies', [SettingsController::class, 'storePolicy']);
            Route::put('grading-policies/{policy}', [SettingsController::class, 'updatePolicy']);
            Route::post('grading-policies/{policy}/lock', [SettingsController::class, 'lockPolicy']);
            Route::post('grading-policies/{policy}/clone', [SettingsController::class, 'clonePolicy']);
            Route::post('grading-policies/{policy}/subject-rules', [SettingsController::class, 'storeSubjectRule']);
            Route::delete('grading-policies/{policy}/subject-rules/{rule}', [SettingsController::class, 'destroySubjectRule']);
            Route::post('grading-policies/{policy}/rule-sets', [SettingsController::class, 'storeRuleSet']);
            Route::post('rule-sets/{ruleSet}/rules', [SettingsController::class, 'storePromotionRule']);
            Route::put('promotion-rules/{rule}', [SettingsController::class, 'updatePromotionRule']);
            Route::delete('promotion-rules/{rule}', [SettingsController::class, 'destroyPromotionRule']);
        });

        // ---- Compliance ---------------------------------------------------
        Route::middleware(['permission:compliance.view', 'module:compliance'])->group(function () {
            Route::get('policies', [PolicyController::class, 'index']);
            Route::get('policies/{policy}', [PolicyController::class, 'show']);
            Route::get('compliance/calendar', [ComplianceController::class, 'calendar']);
            Route::get('compliance/consents', [ComplianceController::class, 'consents']);
        });
        Route::middleware(['permission:compliance.manage', 'module:compliance'])->group(function () {
            Route::post('policies', [PolicyController::class, 'store']);
            Route::put('policies/{policy}', [PolicyController::class, 'update']);
            Route::post('policies/{policy}/versions', [PolicyController::class, 'storeVersion']);
        });

        // ---- Student services and support --------------------------------
        // Teachers read accommodations through the gradebook and roll-call payloads;
        // plans and referrals need support.view, counselling sessions need
        // support.confidential.
        Route::middleware(['permission:support.view', 'module:support'])->group(function () {
            Route::get('support/plans', [SupportController::class, 'index']);
            Route::get('support/plans/{plan}', [SupportController::class, 'show']);
            Route::get('support/reviews', [SupportController::class, 'reviews']);
            Route::get('support/referrals', [SupportController::class, 'referrals']);
        });
        // Counselling itself is confidential: who is being followed is not
        // visible to a plain support.view holder.
        Route::get('support/sessions', [SupportController::class, 'sessions'])
            ->middleware(['permission:support.confidential', 'module:support']);
        Route::middleware(['permission:support.manage', 'module:support'])->group(function () {
            Route::post('support/plans', [SupportController::class, 'store']);
            Route::put('support/plans/{plan}', [SupportController::class, 'update']);
            Route::post('support/plans/{plan}/goals', [SupportController::class, 'storeGoal']);
            Route::put('support/goals/{goal}', [SupportController::class, 'updateGoal']);
            Route::post('support/plans/{plan}/accommodations', [SupportController::class, 'storeAccommodation']);
            Route::delete('support/accommodations/{accommodation}', [SupportController::class, 'destroyAccommodation']);
            Route::post('support/sessions', [SupportController::class, 'storeSession']);
            Route::post('support/referrals', [SupportController::class, 'storeReferral']);
            Route::post('support/referrals/{referral}/close', [SupportController::class, 'closeReferral']);
        });
        // ---- Safety, drills and safeguarding -----------------------------
        Route::middleware(['permission:safety.view', 'module:safety'])->group(function () {
            Route::get('safety/plans', [SafetyController::class, 'plans']);
            Route::get('safety/drills', [SafetyController::class, 'drills']);
            Route::get('safety/visitors', [SafetyController::class, 'visitors']);
            Route::get('safety/incidents', [SafetyController::class, 'incidents']);
        });
        Route::middleware(['permission:safety.manage', 'module:safety'])->group(function () {
            Route::post('safety/plans', [SafetyController::class, 'storePlan']);
            Route::put('safety/plans/{plan}', [SafetyController::class, 'updatePlan']);
            Route::post('safety/drills', [SafetyController::class, 'storeDrill']);
            Route::post('safety/drills/{drill}/held', [SafetyController::class, 'markDrillHeld']);
            Route::post('safety/visitors', [SafetyController::class, 'signInVisitor']);
            Route::post('safety/visitors/{visitor}/signout', [SafetyController::class, 'signOutVisitor']);
            Route::post('safety/incidents', [SafetyController::class, 'storeIncident']);
        });
        // The safeguarding file is its own confidential gate: an incident's
        // description and the check register never reach a plain safety.view holder.
        Route::middleware(['permission:safety.safeguarding', 'module:safety'])->group(function () {
            Route::get('safety/checks', [SafetyController::class, 'checks']);
            Route::post('safety/checks', [SafetyController::class, 'storeCheck']);
        });

        // ---- Facilities, works and maintenance ---------------------------
        Route::middleware(['permission:facilities.view', 'module:facilities'])->group(function () {
            Route::get('facilities/work-orders', [FacilityController::class, 'workOrders']);
            Route::get('facilities/utilisation', [FacilityController::class, 'utilisation']);
            Route::get('facilities/maintenance', [FacilityController::class, 'maintenance']);
            Route::get('facilities/inspections', [FacilityController::class, 'inspections']);
            Route::get('facilities/assets', [FacilityController::class, 'assets']);
        });
        Route::middleware(['permission:facilities.manage', 'module:facilities'])->group(function () {
            Route::post('facilities/work-orders', [FacilityController::class, 'storeWorkOrder']);
            Route::post('facilities/work-orders/{order}/transition', [FacilityController::class, 'transitionWorkOrder']);
            Route::post('facilities/maintenance', [FacilityController::class, 'storeMaintenance']);
            Route::put('facilities/maintenance/{task}', [FacilityController::class, 'updateMaintenance']);
            Route::post('facilities/inspections', [FacilityController::class, 'storeInspection']);
            Route::post('facilities/assets', [FacilityController::class, 'storeAsset']);
            Route::put('facilities/assets/{asset}', [FacilityController::class, 'updateAsset']);
        });

        // ---- Activities (co-curricular) ---------------------------------
        Route::middleware(['permission:activities.view', 'module:activities'])->group(function () {
            Route::get('activities', [ActivityController::class, 'index']);
            Route::get('activities/{activity}/members', [ActivityController::class, 'members']);
            Route::get('activities/{activity}/events', [ActivityController::class, 'events']);
            Route::get('activities/events/{event}/consents', [ActivityController::class, 'consents']);
            Route::get('activities/eligibility', [ActivityController::class, 'checkEligibility']);
            Route::get('students/{student}/activities', [ActivityController::class, 'studentActivities']);
        });
        Route::middleware(['permission:activities.manage', 'module:activities'])->group(function () {
            Route::post('activities', [ActivityController::class, 'store']);
            Route::put('activities/{activity}', [ActivityController::class, 'update']);
            Route::post('activities/{activity}/members', [ActivityController::class, 'addMember']);
            Route::delete('activities/members/{member}', [ActivityController::class, 'removeMember']);
            Route::post('activities/{activity}/events', [ActivityController::class, 'storeEvent']);
            Route::put('activities/events/{event}', [ActivityController::class, 'updateEvent']);
            Route::post('activities/events/{event}/consents', [ActivityController::class, 'recordConsent']);
        });

        // ---- Communications ---------------------------------------------
        Route::middleware(['permission:comms.view', 'module:comms'])->group(function () {
            Route::get('comms/templates', [CommunicationController::class, 'templates']);
            Route::get('comms/outbox', [CommunicationController::class, 'outbox']);
            Route::get('comms/announcements', [CommunicationController::class, 'announcements']);
        });
        Route::middleware(['permission:comms.send', 'module:comms'])->group(function () {
            Route::post('comms/templates', [CommunicationController::class, 'storeTemplate']);
            Route::put('comms/templates/{template}', [CommunicationController::class, 'updateTemplate']);
            Route::post('comms/templates/{template}/approve', [CommunicationController::class, 'approveTemplate']);
            Route::post('comms/messages/{message}/retry', [CommunicationController::class, 'retry']);
        });
        Route::post('comms/announcements', [CommunicationController::class, 'storeAnnouncement'])
            ->middleware(['permission:announcements.manage', 'module:comms']);

        // ---- Family portal -------------------------------------------------
        // portal.view is only the door: each child's link flags are checked again
        // inside the service, so an id in the URL grants nothing on its own.
        Route::prefix('portal')->middleware(['permission:portal.view', 'module:portal'])->group(function () {
            Route::get('me', [PortalController::class, 'me']);
            Route::get('children', [PortalController::class, 'children']);
            Route::get('children/{student}/attendance', [PortalController::class, 'attendance']);
            Route::get('children/{student}/grades', [PortalController::class, 'grades']);
            Route::get('children/{student}/report-cards', [PortalController::class, 'reportCards']);
            Route::get('children/{student}/invoices', [PortalController::class, 'invoices']);
            Route::get('children/{student}/receipts', [PortalController::class, 'receipts']);
            Route::get('announcements', [PortalController::class, 'announcements']);
            Route::get('meetings', [PortalController::class, 'meetings']);
            Route::post('conferences/{slot}/book', [PortalController::class, 'bookConference']);
            Route::post('conference-bookings/{booking}/cancel', [PortalController::class, 'cancelBooking']);
            Route::get('complaints', [PortalController::class, 'complaints']);
            Route::post('complaints', [PortalController::class, 'storeComplaint']);
        });

        Route::middleware(['permission:conferences.manage', 'module:comms'])->group(function () {
            Route::get('conferences/slots', [ConferenceController::class, 'slots']);
            Route::post('conferences/slots', [ConferenceController::class, 'storeSlot']);
            Route::get('conferences/bookings', [ConferenceController::class, 'bookings']);
        });

        Route::middleware(['permission:complaints.manage', 'module:comms'])->group(function () {
            Route::get('complaints', [ConferenceController::class, 'complaints']);
            Route::post('complaints/{complaint}/respond', [ConferenceController::class, 'respond']);
            Route::post('complaints/{complaint}/escalate', [ConferenceController::class, 'escalate']);
        });

        // ---- Vision, mission and strategy --------------------------------
        Route::middleware(['permission:strategy.view', 'module:strategy'])->group(function () {
            Route::get('strategy/plans', [StrategyController::class, 'index']);
            Route::get('strategy/plans/{plan}', [StrategyController::class, 'show']);
            Route::get('strategy/plans/{plan}/review', [StrategyController::class, 'review']);
            Route::get('strategy/metrics', [StrategyController::class, 'metrics']);
        });
        Route::middleware(['permission:strategy.manage', 'module:strategy'])->group(function () {
            Route::post('strategy/plans', [StrategyController::class, 'store']);
            Route::put('strategy/plans/{plan}', [StrategyController::class, 'update']);
            Route::post('strategy/plans/{plan}/approve', [StrategyController::class, 'approve']);
            Route::post('strategy/plans/{plan}/new-version', [StrategyController::class, 'newVersion']);
            Route::post('strategy/plans/{plan}/goals', [StrategyController::class, 'storeGoal']);
            Route::put('strategy/goals/{goal}', [StrategyController::class, 'updateGoal']);
            Route::post('strategy/goals/{goal}/progress', [StrategyController::class, 'storeProgress']);
        });

        // ---- Equity, inclusion and student voice -------------------------
        Route::middleware(['permission:equity.view', 'module:equity'])->group(function () {
            Route::get('equity/report', [EquityController::class, 'report']);
            Route::get('equity/export', [EquityController::class, 'export']);
            Route::get('equity/flags', [EquityController::class, 'flags']);
        });
        Route::middleware(['permission:equity.manage', 'module:equity'])->group(function () {
            Route::post('equity/flags', [EquityController::class, 'storeFlag']);
            Route::delete('equity/flags/{flag}', [EquityController::class, 'destroyFlag']);
        });

        // ---- Discipline --------------------------------------------------
        Route::middleware(['permission:discipline.view', 'module:discipline'])->group(function () {
            Route::get('discipline/incidents', [DisciplineController::class, 'index']);
            Route::get('discipline/incidents/{incident}', [DisciplineController::class, 'show']);
            Route::get('discipline/categories', [DisciplineController::class, 'categories']);
            Route::get('discipline/watchlist', [DisciplineController::class, 'watchlist']);
            Route::get('discipline/stats', [DisciplineController::class, 'stats']);
            Route::get('discipline/export', [DisciplineController::class, 'export']);
        });
        Route::middleware(['permission:discipline.manage', 'module:discipline'])->group(function () {
            Route::post('discipline/incidents', [DisciplineController::class, 'store']);
            Route::post('discipline/incidents/{incident}/actions', [DisciplineController::class, 'storeAction']);
            Route::get('discipline/approvers', [DisciplineController::class, 'approvers']);
            Route::post('discipline/categories', [DisciplineController::class, 'storeCategory']);
            Route::put('discipline/categories/{category}', [DisciplineController::class, 'updateCategory']);
        });
        Route::middleware(['permission:discipline.appeal', 'module:discipline'])->group(function () {
            Route::post('discipline/actions/{action}/appeals', [DisciplineController::class, 'storeAppeal']);
            Route::post('discipline/appeals/{appeal}/close', [DisciplineController::class, 'closeAppeal']);
        });

        // Health records keep their existing medical gate.
        Route::middleware(['permission:students.medical', 'module:people'])->group(function () {
            Route::get('support/immunizations', [SupportController::class, 'immunizations']);
            Route::post('support/immunizations', [SupportController::class, 'storeImmunization']);
            Route::get('support/medications', [SupportController::class, 'medications']);
            Route::post('support/medications', [SupportController::class, 'storeMedication']);
        });

        // ---- Finance -----------------------------------------------------
        Route::middleware(['permission:finance.view', 'module:finance'])->group(function () {
            Route::get('charges', [ChargeController::class, 'index']);
            Route::get('charges/{charge}/adjustments', [ChargeController::class, 'adjustments']);
            Route::get('finance/balances', [ChargeController::class, 'balances']);
            Route::get('payments', [PaymentController::class, 'index']);
            Route::get('payments/{payment}', [PaymentController::class, 'show']);
            Route::get('receipts', [PaymentController::class, 'receipts']);
            Route::get('receipts/{receipt}', [PaymentController::class, 'receipt']);
            Route::get('finance/reversals', [PaymentController::class, 'reversals']);
            Route::get('finance/summary', [FinanceReportController::class, 'summary']);
            Route::get('finance/cash-closings', [FinanceReportController::class, 'cashClosings']);
            Route::get('finance/generation-runs', fn () => FeeGenerationRun::orderByDesc('id')->limit(50)->get());
            Route::get('expenses', [ExpenseController::class, 'index']);
            Route::get('finance/student-discounts', [FeeController::class, 'studentDiscounts']);
        });
        Route::middleware(['permission:finance.manage', 'module:finance'])->group(function () {
            Route::post('charges', [ChargeController::class, 'store']);
            Route::post('charges/{charge}/cancel', [ChargeController::class, 'cancel']);
            Route::post('charges/{charge}/adjustments', [ChargeController::class, 'storeAdjustment']);
            Route::post('payments', [PaymentController::class, 'store']);
            Route::post('payments/{payment}/verify', [PaymentController::class, 'verify']);
            Route::post('payments/{payment}/allocate', [PaymentController::class, 'allocate']);
            Route::post('payments/{payment}/reversal', [PaymentController::class, 'requestReversal']);
            Route::post('finance/reversals/{reversal}/approve', [PaymentController::class, 'approveReversal']);
            Route::post('finance/cash-closings', [FinanceReportController::class, 'closeCash']);
            Route::post('finance/fees/generate', [FeeController::class, 'generate']);
            Route::post('finance/penalties/run', [FeeController::class, 'runPenalties']);
            Route::post('finance/student-discounts', [FeeController::class, 'grantDiscount']);
            Route::post('expenses', [ExpenseController::class, 'store']);
        });
        Route::post('finance/adjustments/{adjustment}/decide', [ChargeController::class, 'decideAdjustment'])->middleware(['permission:finance.approve', 'module:finance']);
        Route::post('finance/student-discounts/{studentDiscount}/decide', [FeeController::class, 'decideDiscount'])->middleware(['permission:finance.approve', 'module:finance']);
        Route::post('expenses/{expense}/decide', [ExpenseController::class, 'decide'])->middleware(['permission:finance.approve', 'module:finance']);

        // ---- Users and audit ---------------------------------------------
        Route::middleware(['permission:users.manage', 'module:admin'])->group(function () {
            Route::get('users', [UserController::class, 'index']);
            Route::post('users', [UserController::class, 'store']);
            Route::put('users/{user}', [UserController::class, 'update']);
            Route::delete('users/{user}', [UserController::class, 'destroy']);
            Route::get('roles', [UserController::class, 'roles']);
            Route::post('users/{user}/grant-role', [UserController::class, 'grantTemporaryRole']);
            Route::get('users/{user}/login-history', [UserController::class, 'loginHistory']);
        });
        Route::get('audit', [AuditController::class, 'index'])->middleware(['permission:audit.view', 'module:admin']);
        Route::get('audit/logs', [AuditController::class, 'logs'])->middleware(['permission:audit.view', 'module:admin']);
    });
});
