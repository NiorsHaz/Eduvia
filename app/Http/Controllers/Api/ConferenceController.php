<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Rules\TenantExists;
use App\Services\PortalService;
/** Staff side of the portal: conference slots, their bookings and complaints. */
use Illuminate\Http\Request;

class ConferenceController extends Controller
{
    public function __construct(private readonly PortalService $portal) {}

    public function slots()
    {
        return $this->portal->slots();
    }

    public function storeSlot(Request $request)
    {
        $data = $request->validate([
            'staff_id' => ['required', 'integer', new TenantExists('staff')],
            'term_id' => ['nullable', 'integer', new TenantExists('terms')],
            'conference_date' => 'required|date|after_or_equal:today',
            'start_time' => 'required|date_format:H:i',
            'duration_minutes' => 'nullable|integer|min:5|max:120',
            'capacity' => 'nullable|integer|min:1|max:50',
            'location' => 'nullable|string|max:120',
            'is_active' => 'sometimes|boolean',
        ]);

        return response()->json($this->portal->storeSlot($data, $request->user()), 201);
    }

    public function bookings()
    {
        return $this->portal->bookings();
    }

    public function complaints()
    {
        return [
            'items' => $this->portal->staffComplaints(),
            'summary' => $this->portal->complaintSummary(),
        ];
    }

    public function respond(Request $request, Complaint $complaint)
    {
        $data = $request->validate([
            'response' => 'required|string|max:4000',
            'status' => 'sometimes|in:acknowledged,resolved,rejected',
            'resolution' => 'nullable|string|max:4000',
        ]);

        return $this->portal->complaintPayload($this->portal->respond($complaint, $data, $request->user()));
    }

    public function escalate(Request $request, Complaint $complaint)
    {
        return $this->portal->complaintPayload($this->portal->escalate($complaint, $request->user()));
    }
}
