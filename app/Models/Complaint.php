<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Complaint extends Model
{
    public const CATEGORIES = ['fees', 'academic', 'discipline', 'safety', 'other'];

    public const STATUSES = ['submitted', 'acknowledged', 'escalated', 'resolved', 'rejected'];

    protected $guarded = [];

    protected $casts = [
        'response_due_at' => 'datetime',
        'responded_at' => 'datetime',
        'escalated_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class, 'submitted_by_guardian');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
