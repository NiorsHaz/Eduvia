<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportGoal extends Model
{
    use BelongsToSchool;

    protected $guarded = ['school_id'];

    protected $attributes = [
        'progress' => 0,
    ];

    protected $casts = [
        'progress' => 'integer',
        'reviewed_on' => 'date:Y-m-d',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SupportPlan::class, 'support_plan_id');
    }
}
