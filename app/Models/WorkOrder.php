<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrder extends Model
{
    public const STATUSES = ['open', 'assigned', 'in_progress', 'done', 'verified'];

    public const CATEGORIES = ['repair', 'cleaning', 'safety', 'electrical', 'plumbing', 'furniture', 'other'];

    public const PRIORITIES = ['low', 'normal', 'urgent'];

    protected $guarded = [];

    protected $casts = [
        'opened_at' => 'datetime',
        'due_on' => 'date',
        'closed_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned_staff_id');
    }

    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_user_id');
    }

    public function getOpenAttribute(): bool
    {
        return $this->status !== 'verified';
    }
}
