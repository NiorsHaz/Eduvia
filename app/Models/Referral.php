<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Referral extends Model
{
    use BelongsToSchool;

    protected $guarded = ['school_id'];

    protected $attributes = [
        'status' => 'open',
    ];

    protected $casts = [
        'referred_on' => 'date:Y-m-d',
        'closed_on' => 'date:Y-m-d',
    ];

    public const STATUSES = ['open', 'in_progress', 'closed', 'cancelled'];

    public const SERVICES = ['psychology', 'speech', 'medical', 'social_work', 'external_school', 'other'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
