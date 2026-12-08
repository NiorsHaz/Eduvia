<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\Charge;
use App\Models\Complaint;
use App\Models\ConferenceBooking;
use App\Models\ConferenceSlot;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\SubjectTermResult;
use App\Models\TermResult;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Area 15: the family portal. Every query is scoped by the signed-in account's
 * own verified guardian links — never by an id in the request — and each child
 * carries its own view flags. A guardian who cannot see finance gets a 403 from
 * the endpoint itself, not an empty screen.
 */
class PortalService
{
    public const RESPONSE_DAYS = 5;

    public const ESCALATION_DAYS = 10;

    public function children(User $user): array
    {
        $guardian = $user->guardian;

        if ($guardian) {
            return StudentGuardian::query()
                ->where('guardian_id', $guardian->id)
                ->whereNotNull('verified_at')
                ->whereNull('revoked_at')
                ->with(['student.currentEnrollment.classroom.level'])
                ->orderBy('student_id')
                ->get()
                ->map(fn (StudentGuardian $link) => $this->childPayload($link->student, [
                    'can_view_academic' => (bool) $link->can_view_academic,
                    'can_view_finance' => (bool) $link->can_view_finance,
                    'relationship' => $link->relationship,
                ]))
                ->filter()
                ->values()
                ->all();
        }

        // A student account sees exactly one child: themselves, and no finance.
        $student = Student::query()->where('user_id', $user->id)->with('currentEnrollment.classroom.level')->first();

        return $student ? [$this->childPayload($student, [
            'can_view_academic' => true,
            'can_view_finance' => false,
            'relationship' => 'self',
        ])] : [];
    }

    private function childPayload(?Student $student, array $flags): ?array
    {
        if (! $student) {
            return null;
        }

        $enrollment = $student->currentEnrollment;

        return [
            'id' => $student->id,
            'name' => trim($student->first_name.' '.$student->last_name),
            'student_number' => $student->student_number,
            'status' => $student->status,
            'class_id' => $enrollment?->class_id,
            'class' => $enrollment?->classroom?->name,
            'level_id' => $enrollment?->classroom?->level_id,
            'level' => $enrollment?->classroom?->level?->name,
            'can_view_academic' => $flags['can_view_academic'],
            'can_view_finance' => $flags['can_view_finance'],
            'relationship' => $flags['relationship'],
        ];
    }

    /** Resolve one child and enforce the link flag for the capability asked for. */
    public function child(User $user, int $studentId, string $capability = 'academic'): array
    {
        foreach ($this->children($user) as $child) {
            if ($child['id'] !== $studentId) {
                continue;
            }

            $flag = $capability === 'finance' ? 'can_view_finance' : 'can_view_academic';

            if (! $child[$flag]) {
                throw new AuthorizationException('Votre accès à cet élève ne couvre pas cette information.');
            }

            return $child;
        }

        throw new AuthorizationException('Cet élève n’est pas rattaché à votre compte.');
    }

    public function attendance(Student $student): array
    {
        $records = AttendanceRecord::query()
            ->with('session:id,session_date,term_id,class_id')
            ->where('student_id', $student->id)
            ->orderByDesc('id')
            ->limit(120)
            ->get();

        return [
            'records' => $records->map(fn (AttendanceRecord $record) => [
                'id' => $record->id,
                'date' => $record->session?->session_date?->toDateString(),
                'status' => $record->status,
                'minutes_late' => $record->minutes_late,
                'note' => $record->note,
            ])->all(),
            'summary' => $records->groupBy('status')->map->count()->all(),
        ];
    }

    /** Only validated assessments reach a family: unvalidated marks stay internal. */
    public function grades(Student $student): array
    {
        $grades = Grade::query()
            ->where('student_id', $student->id)
            ->whereHas('assessment', fn ($query) => $query->where('status', 'validated'))
            ->with([
                'assessment:id,title,assessment_date,max_score,assessment_type_id,term_id,class_subject_teacher_id',
                'assessment.type:id,name',
                'assessment.classSubjectTeacher:id,subject_id',
                'assessment.classSubjectTeacher.subject:id,name',
            ])
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return [
            'grades' => $grades->map(fn (Grade $grade) => [
                'id' => $grade->id,
                'assessment' => $grade->assessment?->title,
                'subject' => $grade->assessment?->classSubjectTeacher?->subject?->name,
                'type' => $grade->assessment?->type?->name,
                'date' => $grade->assessment?->assessment_date?->toDateString(),
                'score' => $grade->score !== null ? (float) $grade->score : null,
                'max_score' => $grade->assessment?->max_score !== null ? (float) $grade->assessment->max_score : null,
                'status' => $grade->status,
                'comment' => $grade->comment,
            ])->all(),
            'terms' => TermResult::query()
                ->where('student_id', $student->id)
                ->with('term:id,name,sequence')
                ->orderByDesc('computed_at')
                ->get()
                ->map(fn (TermResult $result) => [
                    'term' => $result->term?->name,
                    'average' => $result->average !== null ? (float) $result->average : null,
                    'rank' => $result->rank,
                    'class_average' => $result->class_average !== null ? (float) $result->class_average : null,
                    'days_absent' => $result->days_absent,
                ])->all(),
            'subjects' => SubjectTermResult::query()
                ->where('student_id', $student->id)
                ->with('subject:id,name')
                ->orderByDesc('id')
                ->limit(60)
                ->get()
                ->map(fn (SubjectTermResult $result) => [
                    'subject' => $result->subject?->name,
                    'term_id' => $result->term_id,
                    'average' => $result->average !== null ? (float) $result->average : null,
                    'coefficient' => $result->coefficient !== null ? (float) $result->coefficient : null,
                ])->all(),
        ];
    }

    public function reportCards(Student $student): array
    {
        return ReportCard::query()
            ->where('student_id', $student->id)
            ->where('status', 'published')
            ->with(['term:id,name,sequence', 'classroom:id,name'])
            ->orderByDesc('published_at')
            ->get()
            ->map(fn (ReportCard $card) => [
                'id' => $card->id,
                'term' => $card->term?->name,
                'class' => $card->classroom?->name,
                'average' => $card->snapshot['average'] ?? null,
                'rank' => $card->snapshot['rank'] ?? null,
                'version' => $card->version,
                'published_at' => $card->published_at?->toDateString(),
                'snapshot' => $card->snapshot,
            ])->all();
    }

    public function invoices(Student $student): array
    {
        $charges = Charge::query()
            ->where('student_id', $student->id)
            ->where('status', 'open')
            ->with('feeCategory:id,name')
            ->orderBy('due_date')
            ->get();

        $rows = $charges->map(fn (Charge $charge) => [
            'id' => $charge->id,
            'description' => $charge->description,
            'category' => $charge->feeCategory?->name,
            'due_date' => $charge->due_date?->toDateString(),
            'amount' => $charge->amount,
            'balances' => $charge->balances(),
        ]);

        return [
            'charges' => $rows->all(),
            'invoices' => Invoice::query()
                ->where('student_id', $student->id)
                ->where('status', 'issued')
                ->orderByDesc('issue_date')
                ->limit(50)
                ->get()
                ->map(fn (Invoice $invoice) => [
                    'id' => $invoice->id,
                    'number' => $invoice->invoice_number,
                    'issue_date' => $invoice->issue_date?->toDateString(),
                    'due_date' => $invoice->due_date?->toDateString(),
                    'status' => $invoice->status,
                ])->all(),
            'summary' => [
                'outstanding' => (int) $rows->sum(fn (array $row) => $row['balances']['outstanding']),
                'overdue' => (int) $rows->filter(fn (array $row) => $row['balances']['is_overdue'])
                    ->sum(fn (array $row) => $row['balances']['outstanding']),
            ],
        ];
    }

    public function receipts(Student $student): array
    {
        $tenantId = app(TenantContext::class)->id();

        $paymentIds = DB::table('payment_allocations')
            ->join('charges', 'charges.id', '=', 'payment_allocations.charge_id')
            ->where('payment_allocations.school_id', $tenantId)
            ->where('charges.school_id', $tenantId)
            ->where('charges.student_id', $student->id)
            ->pluck('payment_allocations.payment_id')
            ->unique()
            ->values();

        return Receipt::query()
            ->whereIn('payment_id', $paymentIds)
            ->with('payment:id,amount,paid_at,payment_method_id')
            ->orderByDesc('issued_at')
            ->get()
            ->map(fn (Receipt $receipt) => [
                'id' => $receipt->id,
                'number' => $receipt->receipt_number,
                'issued_at' => $receipt->issued_at?->toDateTimeString(),
                'status' => $receipt->status,
                'amount' => $receipt->payment?->amount,
                'paid_at' => $receipt->payment?->paid_at?->toDateTimeString(),
            ])->all();
    }

    public function announcements(User $user): array
    {
        $children = collect($this->children($user));

        $studentIds = $children->pluck('id')->map(fn ($id) => (string) $id);
        $classIds = $children->pluck('class_id')->filter()->map(fn ($id) => (string) $id);
        $levelIds = $children->pluck('level_id')->filter()->map(fn ($id) => (string) $id);
        $role = $user->hasRole('student') ? 'student' : 'guardian';

        return Announcement::query()
            ->whereNotNull('published_at')
            ->where(function ($query) use ($studentIds, $classIds, $levelIds, $role) {
                $query->where(fn ($q) => $q->where('audience_type', 'student')->whereIn('audience_ref', $studentIds))
                    ->orWhere(fn ($q) => $q->where('audience_type', 'class')->whereIn('audience_ref', $classIds))
                    ->orWhere(fn ($q) => $q->where('audience_type', 'level')->whereIn('audience_ref', $levelIds))
                    ->orWhere(fn ($q) => $q->where('audience_type', 'role')->where('audience_ref', $role));
            })
            ->orderByDesc('published_at')
            ->limit(50)
            ->get()
            ->map(fn (Announcement $announcement) => [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'body' => $announcement->body,
                'published_at' => $announcement->published_at?->toDateTimeString(),
            ])->all();
    }

    public function meetings(User $user): array
    {
        $guardian = $user->guardian;

        if (! $guardian) {
            return ['bookings' => [], 'slots' => []];
        }

        $booked = ConferenceBooking::query()
            ->where('guardian_id', $guardian->id)
            ->with(['slot.staff:id,first_name,last_name', 'student:id,first_name,last_name'])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->groupBy('slot_id');

        return [
            'bookings' => $booked->flatten()->map(fn (ConferenceBooking $booking) => $this->bookingPayload($booking))->values()->all(),
            'slots' => $this->openSlots($booked),
        ];
    }

    private function openSlots($booked): array
    {
        return ConferenceSlot::query()
            ->where('is_active', true)
            ->whereDate('conference_date', '>=', today())
            ->with('staff:id,first_name,last_name')
            ->withCount(['bookings as booked_count' => fn ($query) => $query->where('status', 'booked')])
            ->orderBy('conference_date')
            ->orderBy('start_time')
            ->get()
            ->map(fn (ConferenceSlot $slot) => [
                'id' => $slot->id,
                'staff' => $slot->staff?->full_name,
                'date' => $slot->conference_date?->toDateString(),
                'start_time' => $slot->start_time,
                'duration_minutes' => $slot->duration_minutes,
                'capacity' => $slot->capacity,
                'booked' => $slot->booked_count,
                'remaining' => max(0, $slot->capacity - $slot->booked_count),
                'location' => $slot->location,
                'already_booked' => $booked->has($slot->id),
            ])->all();
    }

    private function bookingPayload(ConferenceBooking $booking): array
    {
        return [
            'id' => $booking->id,
            'student' => trim(($booking->student?->first_name ?? '').' '.($booking->student?->last_name ?? '')),
            'staff' => $booking->slot?->staff?->full_name,
            'date' => $booking->slot?->conference_date?->toDateString(),
            'start_time' => $booking->slot?->start_time,
            'status' => $booking->status,
            'notes' => $booking->notes,
        ];
    }

    /** Capacity is checked inside a row lock: two parents cannot take the last seat. */
    public function bookSlot(User $user, ConferenceSlot $slot, array $data): ConferenceBooking
    {
        $guardian = $user->guardian;

        if (! $guardian) {
            throw ValidationException::withMessages(['slot' => 'Seul un tuteur peut réserver un rendez-vous.']);
        }

        $this->child($user, (int) $data['student_id']);

        return DB::transaction(function () use ($guardian, $slot, $data) {
            $locked = ConferenceSlot::query()->lockForUpdate()->findOrFail($slot->id);

            if (! $locked->is_active || $locked->conference_date->lt(today())) {
                throw ValidationException::withMessages(['slot' => 'Ce créneau n’est plus disponible.']);
            }

            $booked = ConferenceBooking::query()
                ->where('slot_id', $locked->id)
                ->where('status', 'booked')
                ->count();

            if ($booked >= $locked->capacity) {
                throw ValidationException::withMessages(['slot' => 'Ce créneau est complet.']);
            }

            $existing = ConferenceBooking::query()
                ->where('slot_id', $locked->id)
                ->where('student_id', $data['student_id'])
                ->where('status', 'booked')
                ->first();

            if ($existing) {
                return $existing;
            }

            $booking = ConferenceBooking::create([
                'slot_id' => $locked->id,
                'guardian_id' => $guardian->id,
                'student_id' => $data['student_id'],
                'status' => 'booked',
                'notes' => $data['notes'] ?? null,
            ]);

            activity('portal')
                ->performedOn($booking)
                ->withProperties(['slot_id' => $locked->id, 'student_id' => $booking->student_id])
                ->log('conference.booked');

            return $booking;
        });
    }

    public function cancelBooking(User $user, ConferenceBooking $booking): ConferenceBooking
    {
        $guardian = $user->guardian;

        if (! $guardian || $booking->guardian_id !== $guardian->id) {
            throw new AuthorizationException('Cette réservation ne vous appartient pas.');
        }

        $booking->forceFill(['status' => 'cancelled'])->save();

        activity('portal')
            ->performedOn($booking)
            ->withProperties(['slot_id' => $booking->slot_id])
            ->log('conference.cancelled');

        return $booking;
    }

    public function complaints(User $user): array
    {
        $guardian = $user->guardian;

        if (! $guardian) {
            return [];
        }

        return Complaint::query()
            ->where('submitted_by_guardian', $guardian->id)
            ->with('student:id,first_name,last_name')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Complaint $complaint) => $this->complaintPayload($complaint))
            ->all();
    }

    public function fileComplaint(User $user, array $data): Complaint
    {
        $guardian = $user->guardian;

        if (! $guardian) {
            throw ValidationException::withMessages(['guardian' => 'Seul un tuteur peut déposer une réclamation.']);
        }

        if (! empty($data['student_id'])) {
            $this->child($user, (int) $data['student_id']);
        }

        $complaint = Complaint::create([
            'submitted_by_guardian' => $guardian->id,
            'student_id' => $data['student_id'] ?? null,
            'category' => $data['category'],
            'description' => $data['description'],
            'status' => 'submitted',
            'response_due_at' => now()->addDays(self::RESPONSE_DAYS),
        ]);

        activity('portal')
            ->performedOn($complaint)
            ->withProperties(['category' => $complaint->category, 'student_id' => $complaint->student_id])
            ->log('complaint.filed');

        return $complaint;
    }

    public function complaintPayload(Complaint $complaint): array
    {
        $overdue = $complaint->resolved_at === null
            && $complaint->response_due_at !== null
            && $complaint->response_due_at->isPast();

        return [
            'id' => $complaint->id,
            'category' => $complaint->category,
            'description' => $complaint->description,
            'student' => trim(($complaint->student?->first_name ?? '').' '.($complaint->student?->last_name ?? '')),
            'guardian' => trim(($complaint->guardian?->first_name ?? '').' '.($complaint->guardian?->last_name ?? '')),
            'status' => $complaint->status,
            'response' => $complaint->response,
            'resolution' => $complaint->resolution,
            'response_due_at' => $complaint->response_due_at?->toDateTimeString(),
            'responded_at' => $complaint->responded_at?->toDateTimeString(),
            'escalated_at' => $complaint->escalated_at?->toDateTimeString(),
            'resolved_at' => $complaint->resolved_at?->toDateTimeString(),
            'overdue' => $overdue,
            'days_overdue' => $overdue ? (int) $complaint->response_due_at->diffInDays(now()) : 0,
        ];
    }

    // ---- Staff side -------------------------------------------------------

    public function slots(): array
    {
        return ConferenceSlot::query()
            ->with('staff:id,first_name,last_name')
            ->withCount([
                'bookings as booked_count' => fn ($query) => $query->where('status', 'booked'),
            ])
            ->orderBy('conference_date')
            ->orderBy('start_time')
            ->limit(200)
            ->get()
            ->map(fn (ConferenceSlot $slot) => [
                'id' => $slot->id,
                'staff_id' => $slot->staff_id,
                'staff' => $slot->staff?->full_name,
                'conference_date' => $slot->conference_date?->toDateString(),
                'start_time' => $slot->start_time,
                'duration_minutes' => $slot->duration_minutes,
                'capacity' => $slot->capacity,
                'booked' => $slot->booked_count,
                'remaining' => max(0, $slot->capacity - $slot->booked_count),
                'location' => $slot->location,
                'is_active' => $slot->is_active,
            ])->all();
    }

    public function storeSlot(array $data, User $actor): ConferenceSlot
    {
        $slot = ConferenceSlot::create($data + [
            'duration_minutes' => $data['duration_minutes'] ?? 15,
            'capacity' => $data['capacity'] ?? 1,
            'is_active' => $data['is_active'] ?? true,
        ]);

        activity('portal')
            ->performedOn($slot)
            ->withProperties(['staff_id' => $slot->staff_id, 'conference_date' => $slot->conference_date?->toDateString()])
            ->log('conference_slot.created');

        return $slot;
    }

    public function bookings(): array
    {
        return ConferenceBooking::query()
            ->with(['slot.staff:id,first_name,last_name', 'guardian:id,first_name,last_name', 'student:id,first_name,last_name'])
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (ConferenceBooking $booking) => $this->bookingPayload($booking) + [
                'guardian' => trim(($booking->guardian?->first_name ?? '').' '.($booking->guardian?->last_name ?? '')),
            ])->all();
    }

    public function staffComplaints(): array
    {
        return Complaint::query()
            ->with(['student:id,first_name,last_name', 'guardian:id,first_name,last_name'])
            ->orderByRaw("CASE status WHEN 'resolved' THEN 2 WHEN 'rejected' THEN 2 ELSE 0 END")
            ->orderBy('response_due_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (Complaint $complaint) => $this->complaintPayload($complaint))
            ->all();
    }

    /** Responding acknowledges or closes; only a resolution closes the clock. */
    public function respond(Complaint $complaint, array $data, User $actor): Complaint
    {
        $status = $data['status'] ?? 'acknowledged';

        if (! in_array($status, ['acknowledged', 'resolved', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'Statut de réponse invalide.']);
        }

        $complaint->forceFill([
            'response' => $data['response'],
            'responded_at' => now(),
            'handled_by' => $actor->id,
            'status' => $status,
            'resolution' => $data['resolution'] ?? $complaint->resolution,
            'resolved_at' => in_array($status, ['resolved', 'rejected'], true) ? now() : $complaint->resolved_at,
        ])->save();

        activity('portal')
            ->performedOn($complaint)
            ->withProperties(['status' => $status])
            ->log('complaint.responded');

        return $complaint;
    }

    /** The second step of the guide's escalation, with a fresh deadline. */
    public function escalate(Complaint $complaint, User $actor): Complaint
    {
        if (in_array($complaint->status, ['resolved', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'Une réclamation clôturée ne peut pas être escaladée.']);
        }

        $complaint->forceFill([
            'status' => 'escalated',
            'escalated_at' => now(),
            'response_due_at' => now()->addDays(self::ESCALATION_DAYS),
            'handled_by' => $actor->id,
        ])->save();

        activity('portal')
            ->performedOn($complaint)
            ->withProperties(['escalated_at' => $complaint->escalated_at?->toDateTimeString()])
            ->log('complaint.escalated');

        return $complaint;
    }

    public function complaintSummary(): array
    {
        $open = Complaint::query()->whereNotIn('status', ['resolved', 'rejected']);

        return [
            'open' => (clone $open)->count(),
            'overdue' => (clone $open)->whereNotNull('response_due_at')->where('response_due_at', '<', now())->count(),
            'escalated' => (clone $open)->where('status', 'escalated')->count(),
        ];
    }
}
