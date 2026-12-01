<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityMember extends Model
{
    public const ROLES = ['member', 'captain'];

    protected $guarded = [];

    protected $casts = [
        'joined_on' => 'date',
        'left_on' => 'date',
        'eligibility_ok' => 'boolean',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}