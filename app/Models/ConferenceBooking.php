<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConferenceBooking extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['booked', 'attended', 'cancelled', 'no_show'];

    protected $guarded = ['school_id'];

    public function slot(): BelongsTo
    {
        return $this->belongsTo(ConferenceSlot::class, 'slot_id');
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
