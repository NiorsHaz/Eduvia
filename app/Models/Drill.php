<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Drill extends Model
{
    use BelongsToSchool;

    public const TYPES = EmergencyPlan::TYPES;

    protected $guarded = ['school_id'];

    protected $casts = [
        'scheduled_on' => 'date',
        'held_at' => 'datetime',
        'duration_minutes' => 'integer',
        'participants' => 'integer',
    ];
}
