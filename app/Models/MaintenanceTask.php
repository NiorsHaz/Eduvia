<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceTask extends Model
{
    public const FREQUENCIES = ['weekly', 'monthly', 'termly', 'annual'];

    public const ASSET_TYPES = ['fire_extinguisher', 'generator', 'boiler', 'roof', 'water_tank', 'lift', 'laboratory', 'other'];

    protected $guarded = [];

    protected $casts = [
        'next_due_on' => 'date',
        'is_active' => 'boolean',
    ];

    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned_staff_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
