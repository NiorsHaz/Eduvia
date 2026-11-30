<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SafetyIncident extends Model
{
    public const TYPES = ['injury', 'violence', 'bullying', 'intrusion', 'fire', 'medical', 'property', 'other'];

    public const STATUSES = ['open', 'investigating', 'closed'];

    protected $guarded = [];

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
