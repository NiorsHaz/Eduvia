<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConferenceBooking extends Model
{
    public const STATUSES = ['booked', 'attended', 'cancelled', 'no_show'];

    protected $guarded = [];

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
