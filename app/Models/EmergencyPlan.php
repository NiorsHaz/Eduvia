<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmergencyPlan extends Model
{
    public const TYPES = ['fire', 'lockdown', 'shelter', 'evacuation', 'medical', 'reunification'];

    protected $guarded = [];

    protected $casts = [
        'approved_on' => 'date',
        'reviewed_on' => 'date',
        'version' => 'integer',
    ];
}
