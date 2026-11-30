<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Drill extends Model
{
    public const TYPES = EmergencyPlan::TYPES;

    protected $guarded = [];

    protected $casts = [
        'scheduled_on' => 'date',
        'held_at' => 'datetime',
        'duration_minutes' => 'integer',
        'participants' => 'integer',
    ];
}
