<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\AssessmentType;
use App\Models\Classroom;
use App\Models\ClassSubjectTeacher;
use App\Models\Complaint;
use App\Models\DisciplineCategory;
use App\Models\Discount;
use App\Models\Document;
use App\Models\EquityFlag;
use App\Models\ExpenseCategory;
use App\Models\FeeCategory;
use App\Models\Guardian;
use App\Models\Level;
use App\Models\PaymentMethod;
use App\Models\Room;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\Staff;
use App\Models\StrategicPlan;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CrossTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'discipline.manage', 'equity.manage', 'facilities.manage', 'safety.manage',
            'conferences.manage', 'finance.manage', 'activities.manage', 'guardians.manage',
            'timetable.manage', 'attendance.manage', 'grading.entry', 'academics.manage',
            'comms.send', 'strategy.manage', 'compliance.manage', 'students.manage',
            'users.manage', 'portal.view', 'settings.manage', 'results.manage',
            'announcements.manage',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function twoSchools(): array
    {
        $own = School::first();
        $other = School::create(['name' => 'Ecole B', 'slug' => 'ecole-b', 'status' => 'active']);

        return [$own, $other];
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create(['status' => 'active']);
        foreach ($permissions as $permission) {
            $user->givePermissionTo($permission);
        }

        return $user;
    }

    public function test_discipline_incident_rejects_other_school_student(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStudent = Student::create(['student_number' => 'STU-OTHER', 'first_name' => 'Other', 'last_name' => 'School', 'date_of_birth' => '2010-01-01']);
        app(TenantContext::class)->set($own);

        $category = DisciplineCategory::create(['name' => 'Cat', 'severity' => 1]);

        $user = $this->userWith('discipline.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/discipline/incidents', [
            'student_id' => $otherStudent->id,
            'discipline_category_id' => $category->id,
            'occurred_at' => now()->toDateTimeString(),
            'description' => 'test',
        ])->assertStatus(422)->assertJsonValidationErrors('student_id');
    }

    public function test_equity_flag_rejects_other_school_student(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStudent = Student::create(['student_number' => 'STU-OTHER', 'first_name' => 'Other', 'last_name' => 'School', 'date_of_birth' => '2010-01-01']);
        app(TenantContext::class)->set($own);

        $user = $this->userWith('equity.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/equity/flags', [
            'student_id' => $otherStudent->id,
            'type' => array_key_first(EquityFlag::TYPES),
        ])->assertStatus(422)->assertJsonValidationErrors('student_id');
    }

    public function test_facility_work_order_rejects_other_school_room(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherRoom = Room::create(['name' => 'Salle B', 'code' => 'SB']);
        app(TenantContext::class)->set($own);

        $user = $this->userWith('facilities.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/facilities/work-orders', [
            'title' => 'Test',
            'category' => WorkOrder::CATEGORIES[0],
            'room_id' => $otherRoom->id,
        ])->assertStatus(422)->assertJsonValidationErrors('room_id');
    }

    public function test_safety_visitor_rejects_other_school_host_staff(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStaff = Staff::create(['employee_number' => 'EMP-'.fake()->unique()->numberBetween(1000, 9999), 'first_name' => 'Other', 'last_name' => 'Staff', 'email' => 'other-staff@example.test', 'position' => 'Enseignant', 'staff_type' => 'teacher']);
        app(TenantContext::class)->set($own);

        $user = $this->userWith('safety.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/safety/visitors', [
            'name' => 'Visitor',
            'purpose' => 'Meeting',
            'host_staff_id' => $otherStaff->id,
        ])->assertStatus(422)->assertJsonValidationErrors('host_staff_id');
    }

    public function test_conference_slot_rejects_other_school_staff(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStaff = Staff::create(['employee_number' => 'EMP-'.fake()->unique()->numberBetween(1000, 9999), 'first_name' => 'Other', 'last_name' => 'Staff', 'email' => 'other-staff2@example.test', 'position' => 'Enseignant', 'staff_type' => 'teacher']);
        app(TenantContext::class)->set($own);

        $user = $this->userWith('conferences.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/conferences/slots', [
            'staff_id' => $otherStaff->id,
            'conference_date' => now()->addDay()->toDateString(),
            'start_time' => '09:00',
        ])->assertStatus(422)->assertJsonValidationErrors('staff_id');
    }

    public function test_expense_rejects_other_school_category(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherCategory = ExpenseCategory::create(['name' => 'Other Cat', 'code' => 'OCAT']);
        app(TenantContext::class)->set($own);

        $user = $this->userWith('finance.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/expenses', [
            'category_id' => $otherCategory->id,
            'description' => 'Test',
            'amount' => 100,
            'expense_date' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('category_id');
    }

    public function test_charge_rejects_other_school_student(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStudent = Student::create(['student_number' => 'STU-OTHER', 'first_name' => 'Other', 'last_name' => 'School', 'date_of_birth' => '2010-01-01']);
        app(TenantContext::class)->set($own);

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $feeCategory = FeeCategory::create(['name' => 'Fees', 'code' => 'FEES']);

        $user = $this->userWith('finance.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/charges', [
            'student_id' => $otherStudent->id,
            'academic_year_id' => $year->id,
            'fee_category_id' => $feeCategory->id,
            'description' => 'Test charge',
            'amount' => 1000,
            'due_date' => now()->addMonth()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('student_id');
    }

    public function test_activity_member_rejects_other_school_student(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStudent = Student::create(['student_number' => 'STU-OTHER', 'first_name' => 'Other', 'last_name' => 'School', 'date_of_birth' => '2010-01-01']);
        app(TenantContext::class)->set($own);

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $term = Term::create(['name' => 'T1', 'academic_year_id' => $year->id, 'sequence' => 1, 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(3)->toDateString()]);
        $activity = Activity::create(['type' => 'club', 'title' => 'Club test', 'term_id' => $term->id, 'is_active' => true]);

        $user = $this->userWith('activities.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/activities/'.$activity->id.'/members', [
            'student_id' => $otherStudent->id,
        ])->assertStatus(422)->assertJsonValidationErrors('student_id');
    }

    public function test_guardian_link_rejects_other_school_guardian(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherGuardian = Guardian::create(['first_name' => 'Other', 'last_name' => 'Guardian', 'phone' => '0340000000']);
        app(TenantContext::class)->set($own);

        $student = Student::create(['student_number' => 'STU-OWN', 'first_name' => 'Own', 'last_name' => 'Student', 'date_of_birth' => '2010-01-01']);

        $user = $this->userWith('guardians.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/students/'.$student->id.'/guardians', [
            'guardian_id' => $otherGuardian->id,
        ])->assertStatus(422)->assertJsonValidationErrors('guardian_id');
    }

    public function test_portal_complaint_rejects_other_school_student(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStudent = Student::create(['student_number' => 'STU-OTHER', 'first_name' => 'Other', 'last_name' => 'School', 'date_of_birth' => '2010-01-01']);
        app(TenantContext::class)->set($own);

        $user = $this->userWith('portal.view');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/portal/complaints', [
            'student_id' => $otherStudent->id,
            'category' => Complaint::CATEGORIES[0],
            'description' => 'Test',
        ])->assertStatus(422)->assertJsonValidationErrors('student_id');
    }

    public function test_strategy_goal_rejects_other_school_owner_staff(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStaff = Staff::create(['employee_number' => 'EMP-'.fake()->unique()->numberBetween(1000, 9999), 'first_name' => 'Other', 'last_name' => 'Staff', 'email' => 'other-staff3@example.test', 'position' => 'Enseignant', 'staff_type' => 'teacher']);
        app(TenantContext::class)->set($own);

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $plan = StrategicPlan::create(['name' => 'Plan', 'period_start' => now()->toDateString(), 'period_end' => now()->addMonths(6)->toDateString(), 'status' => 'draft', 'version' => 1]);

        $user = $this->userWith('strategy.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/strategy/plans/'.$plan->id.'/goals', [
            'title' => 'Goal test',
            'metric' => 'attendance_rate',
            'target' => 90,
            'owner_staff_id' => $otherStaff->id,
        ])->assertStatus(422)->assertJsonValidationErrors('owner_staff_id');
    }

    public function test_policy_rejects_other_school_owner_staff(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStaff = Staff::create(['employee_number' => 'EMP-'.fake()->unique()->numberBetween(1000, 9999), 'first_name' => 'Other', 'last_name' => 'Staff', 'email' => 'other-staff4@example.test', 'position' => 'Enseignant', 'staff_type' => 'teacher']);
        app(TenantContext::class)->set($own);

        $user = $this->userWith('compliance.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/policies', [
            'title' => 'Policy test',
            'category' => 'governance',
            'owner_staff_id' => $otherStaff->id,
        ])->assertStatus(422)->assertJsonValidationErrors('owner_staff_id');
    }

    public function test_attendance_store_rejects_other_school_student(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStudent = Student::create(['student_number' => 'STU-OTHER', 'first_name' => 'Other', 'last_name' => 'School', 'date_of_birth' => '2010-01-01']);
        app(TenantContext::class)->set($own);

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $classroom = Classroom::create(['name' => 'Classe A', 'level_id' => Level::first()?->id ?? Level::create(['name' => 'N1', 'code' => 'N1'])->id, 'academic_year_id' => $year->id]);

        $user = $this->userWith('attendance.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/attendance', [
            'class_id' => $classroom->id,
            'session_date' => now()->toDateString(),
            'records' => [['student_id' => $otherStudent->id, 'status' => 'present']],
        ])->assertStatus(422)->assertJsonValidationErrors('records.0.student_id');
    }

    public function test_classroom_assign_subject_rejects_other_school_subject(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherSubject = Subject::create(['name' => 'Other Subj', 'code' => 'OS']);
        app(TenantContext::class)->set($own);

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $level = Level::first() ?? Level::create(['name' => 'N1', 'code' => 'N1']);
        $classroom = Classroom::create(['name' => 'Classe A', 'level_id' => $level->id, 'academic_year_id' => $year->id]);
        $staff = Staff::create(['employee_number' => 'EMP-'.fake()->unique()->numberBetween(1000, 9999), 'first_name' => 'T', 'last_name' => 'S', 'position' => 'Enseignant', 'staff_type' => 'teacher']);

        $user = $this->userWith('academics.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/classes/'.$classroom->id.'/subjects', [
            'subject_id' => $otherSubject->id,
            'staff_id' => $staff->id,
        ])->assertStatus(422)->assertJsonValidationErrors('subject_id');
    }

    public function test_communication_announcement_rejects_other_school_attachment(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherDoc = Document::create(['owner_type' => 'activity', 'owner_id' => 1, 'category' => 'risk_assessment', 'title' => 'doc.pdf', 'storage_path' => 'docs/d.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 100]);
        app(TenantContext::class)->set($own);

        $user = $this->userWith('comms.send', 'announcements.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/comms/announcements', [
            'title' => 'Annonce',
            'body' => 'Body',
            'audience_type' => Announcement::AUDIENCES[0],
            'audience_ref' => '1',
            'attachment_document_id' => $otherDoc->id,
        ])->assertStatus(422)->assertJsonValidationErrors('attachment_document_id');
    }

    public function test_fee_grant_discount_rejects_other_school_student(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStudent = Student::create(['student_number' => 'STU-OTHER', 'first_name' => 'Other', 'last_name' => 'School', 'date_of_birth' => '2010-01-01']);
        app(TenantContext::class)->set($own);

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $discount = Discount::create(['name' => 'D', 'code' => 'D1', 'type' => 'fixed', 'amount' => 100]);

        $user = $this->userWith('finance.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/finance/student-discounts', [
            'student_id' => $otherStudent->id,
            'discount_id' => $discount->id,
            'academic_year_id' => $year->id,
        ])->assertStatus(422)->assertJsonValidationErrors('student_id');
    }

    public function test_gradebook_assessment_rejects_other_school_cst(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherYear = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $otherLevel = Level::first() ?? Level::create(['name' => 'N1', 'code' => 'N1']);
        $otherClass = Classroom::create(['name' => 'Classe B', 'level_id' => $otherLevel->id, 'academic_year_id' => $otherYear->id]);
        $otherSubject = Subject::create(['name' => 'Other Subj', 'code' => 'OS2']);
        $otherStaff = Staff::create(['employee_number' => 'EMP-'.fake()->unique()->numberBetween(1000, 9999), 'first_name' => 'Other', 'last_name' => 'Staff', 'email' => 'other-staff7@example.test', 'position' => 'Enseignant', 'staff_type' => 'teacher']);
        $otherCst = ClassSubjectTeacher::create(['class_id' => $otherClass->id, 'subject_id' => $otherSubject->id, 'staff_id' => $otherStaff->id]);
        app(TenantContext::class)->set($own);

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $term = Term::create(['name' => 'T1', 'academic_year_id' => $year->id, 'sequence' => 1, 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(3)->toDateString()]);
        $type = AssessmentType::create(['name' => 'Quiz', 'code' => 'QZ']);

        $user = $this->userWith('grading.entry');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/assessments', [
            'class_subject_teacher_id' => $otherCst->id,
            'term_id' => $term->id,
            'assessment_type_id' => $type->id,
            'title' => 'Test',
            'max_score' => 20,
        ])->assertStatus(422)->assertJsonValidationErrors('class_subject_teacher_id');
    }

    public function test_payment_store_rejects_other_school_guardian(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherGuardian = Guardian::create(['first_name' => 'Other', 'last_name' => 'Guardian', 'phone' => '0340000001']);
        app(TenantContext::class)->set($own);

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $method = PaymentMethod::create(['name' => 'Cash', 'code' => 'cash']);

        $user = $this->userWith('finance.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/payments', [
            'academic_year_id' => $year->id,
            'payment_method_id' => $method->id,
            'amount' => 1000,
            'payer_guardian_id' => $otherGuardian->id,
        ])->assertStatus(422)->assertJsonValidationErrors('payer_guardian_id');
    }

    public function test_results_compute_term_rejects_other_school_class(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherYear = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $otherLevel = Level::first() ?? Level::create(['name' => 'N1', 'code' => 'N1']);
        $otherClass = Classroom::create(['name' => 'Classe B', 'level_id' => $otherLevel->id, 'academic_year_id' => $otherYear->id]);
        app(TenantContext::class)->set($own);

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $term = Term::create(['name' => 'T1', 'academic_year_id' => $year->id, 'sequence' => 1, 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(3)->toDateString()]);

        $user = $this->userWith('results.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/results/compute-term', [
            'class_id' => $otherClass->id,
            'term_id' => $term->id,
        ])->assertStatus(422)->assertJsonValidationErrors('class_id');
    }

    public function test_settings_store_policy_rejects_other_school_year(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherYear = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        app(TenantContext::class)->set($own);

        $user = $this->userWith('settings.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/grading-policies', [
            'academic_year_id' => $otherYear->id,
        ])->assertStatus(422)->assertJsonValidationErrors('academic_year_id');
    }

    public function test_student_enroll_rejects_other_school_class(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherYear = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $otherLevel = Level::first() ?? Level::create(['name' => 'N1', 'code' => 'N1']);
        $otherClass = Classroom::create(['name' => 'Classe B', 'level_id' => $otherLevel->id, 'academic_year_id' => $otherYear->id]);
        app(TenantContext::class)->set($own);

        $student = Student::create(['student_number' => 'STU-OWN', 'first_name' => 'Own', 'last_name' => 'Student', 'date_of_birth' => '2010-01-01']);

        $user = $this->userWith('students.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/students/'.$student->id.'/enroll', [
            'class_id' => $otherClass->id,
            'start_date' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('class_id');
    }

    public function test_timetable_store_rejects_other_school_staff(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStaff = Staff::create(['employee_number' => 'EMP-'.fake()->unique()->numberBetween(1000, 9999), 'first_name' => 'Other', 'last_name' => 'Staff', 'email' => 'other-staff5@example.test', 'position' => 'Enseignant', 'staff_type' => 'teacher']);
        app(TenantContext::class)->set($own);

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(10)->toDateString(), 'status' => 'active', 'is_current' => true]);
        $level = Level::first() ?? Level::create(['name' => 'N1', 'code' => 'N1']);
        $classroom = Classroom::create(['name' => 'Classe A', 'level_id' => $level->id, 'academic_year_id' => $year->id]);
        $subject = Subject::create(['name' => 'Math', 'code' => 'MATH']);

        $user = $this->userWith('timetable.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/timetable', [
            'academic_year_id' => $year->id,
            'class_id' => $classroom->id,
            'subject_id' => $subject->id,
            'staff_id' => $otherStaff->id,
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '09:00',
            'valid_from' => now()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors('staff_id');
    }

    public function test_user_store_rejects_other_school_staff(): void
    {
        [$own, $other] = $this->twoSchools();
        app(TenantContext::class)->set($other);
        $otherStaff = Staff::create(['employee_number' => 'EMP-'.fake()->unique()->numberBetween(1000, 9999), 'first_name' => 'Other', 'last_name' => 'Staff', 'email' => 'other-staff6@example.test', 'position' => 'Enseignant', 'staff_type' => 'teacher']);
        app(TenantContext::class)->set($own);

        $user = $this->userWith('users.manage');
        SchoolMembership::create(['school_id' => $own->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/users', [
            'name' => 'Test User',
            'email' => 'testuser@example.test',
            'password' => 'password123',
            'staff_id' => $otherStaff->id,
        ])->assertStatus(422)->assertJsonValidationErrors('staff_id');
    }
}
