<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityInspection extends Model
{
    use BelongsToSchool;

    public const TYPES = ['fire', 'electrical', 'water', 'structural', 'lab'];

    protected $guarded = ['school_id'];

    protected $casts = [
        'inspected_on' => 'date',
        'next_due_on' => 'date',
    ];

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
