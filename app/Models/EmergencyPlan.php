<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class EmergencyPlan extends Model
{
    use BelongsToSchool;

    public const TYPES = ['fire', 'lockdown', 'shelter', 'evacuation', 'medical', 'reunification'];

    protected $guarded = ['school_id'];

    protected $casts = [
        'approved_on' => 'date',
        'reviewed_on' => 'date',
        'version' => 'integer',
    ];
}
