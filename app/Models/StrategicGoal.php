<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StrategicGoal extends Model
{
    protected $guarded = [];

    protected $casts = [
        'baseline' => 'decimal:2',
        'target' => 'decimal:2',
        'due_on' => 'date',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(StrategicPlan::class, 'strategic_plan_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'owner_staff_id');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(GoalProgress::class)->orderBy('recorded_on')->orderBy('id');
    }
}
