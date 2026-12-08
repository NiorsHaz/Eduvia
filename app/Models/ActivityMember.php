<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityMember extends Model
{
    use BelongsToSchool;

    public const ROLES = ['member', 'captain'];

    protected $guarded = ['school_id'];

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
