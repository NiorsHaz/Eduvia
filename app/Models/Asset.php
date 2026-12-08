<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Asset extends Model
{
    use BelongsToSchool;

    public const CATEGORIES = ['furniture', 'device', 'textbook', 'sports', 'other'];

    public const STATUSES = ['in_service', 'in_repair', 'retired'];

    protected $guarded = ['school_id'];

    protected $casts = [
        'purchase_on' => 'date',
        'warranty_until' => 'date',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned_to_staff_id');
    }
}
