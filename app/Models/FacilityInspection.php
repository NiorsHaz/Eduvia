<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityInspection extends Model
{
    public const TYPES = ['fire', 'electrical', 'water', 'structural', 'lab'];

    protected $guarded = [];

    protected $casts = [
        'inspected_on' => 'date',
        'next_due_on' => 'date',
    ];

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
