<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StrategicPlan extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['draft', 'approved', 'archived'];

    protected $guarded = ['school_id'];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'approved_on' => 'date',
        'values' => 'array',
        'version' => 'integer',
    ];

    public function goals(): HasMany
    {
        return $this->hasMany(StrategicGoal::class);
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(StrategicPlan::class, 'supersedes_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** An approved plan is a record of what the board signed: only a new version changes it. */
    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }
}
