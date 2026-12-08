<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SafetyIncident extends Model
{
    use BelongsToSchool;

    public const TYPES = ['injury', 'violence', 'bullying', 'intrusion', 'fire', 'medical', 'property', 'other'];

    public const STATUSES = ['open', 'investigating', 'closed'];

    protected $guarded = ['school_id'];

    protected $casts = [
        'occurred_at' => 'datetime',
        'authority_notified_at' => 'datetime',
        'severity' => 'integer',
    ];

    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_user_id');
    }
}
