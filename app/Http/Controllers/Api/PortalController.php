<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\ConferenceBooking;
use App\Models\ConferenceSlot;
use App\Models\Student;
use App\Rules\TenantExists;
use App\Services\PortalService;
use Illuminate\Http\Request;
/**
 * Family portal. The only student id trusted is one the service resolves from
 * the signed-in account's own verified links; every route re-checks the flag.
 */
use Illuminate\Validation\Rule;

class PortalController extends Controller
{
    public function __construct(private readonly PortalService $portal) {}

    public function me(Request $request)
    {
        return ['children' => $this->portal->children($request->user())];
    }

    public function children(Request $request)
    {
        return $this->portal->children($request->user());
    }

    public function attendance(Request $request, Student $student)
    {
        $this->portal->child($request->user(), $student->id);

        return $this->portal->attendance($student);
    }

    public function grades(Request $request, Student $student)
    {
        $this->portal->child($request->user(), $student->id);

        return $this->portal->grades($student);
    }

    public function reportCards(Request $request, Student $student)
    {
        $this->portal->child($request->user(), $student->id);

        return $this->portal->reportCards($student);
    }

    public function invoices(Request $request, Student $student)
    {
        $this->portal->child($request->user(), $student->id, 'finance');

        return $this->portal->invoices($student);
    }

    public function receipts(Request $request, Student $student)
    {
        $this->portal->child($request->user(), $student->id, 'finance');

        return $this->portal->receipts($student);
    }

    public function announcements(Request $request)
    {
        return $this->portal->announcements($request->user());
    }

    public function meetings(Request $request)
    {
        return $this->portal->meetings($request->user());
    }

    public function bookConference(Request $request, ConferenceSlot $slot)
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', new TenantExists('students')],
            'notes' => 'nullable|string|max:1000',
        ]);

        $booking = $this->portal->bookSlot($request->user(), $slot, $data);

        return response()->json([
            'id' => $booking->id,
            'status' => $booking->status,
            'slot_id' => $booking->slot_id,
            'student_id' => $booking->student_id,
        ], 201);
    }

    public function cancelBooking(Request $request, ConferenceBooking $booking)
    {
        $booking = $this->portal->cancelBooking($request->user(), $booking);

        return ['id' => $booking->id, 'status' => $booking->status];
    }

    public function complaints(Request $request)
    {
        return $this->portal->complaints($request->user());
    }

    public function storeComplaint(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['nullable', 'integer', new TenantExists('students')],
            'category' => ['required', Rule::in(Complaint::CATEGORIES)],
            'description' => 'required|string|max:4000',
        ]);

        $complaint = $this->portal->fileComplaint($request->user(), $data);

        return response()->json($this->portal->complaintPayload($complaint), 201);
    }
}
