<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Policy extends Model
{
    use BelongsToSchool;

    protected $guarded = ['school_id'];

    protected $attributes = [
        'category' => 'governance',
        'status' => 'draft',
        'current_version' => 0,
    ];

    protected $casts = [
        'approved_on' => 'date:Y-m-d',
        'review_due_on' => 'date:Y-m-d',
        'current_version' => 'integer',
    ];

    public function versions(): HasMany
    {
        return $this->hasMany(PolicyVersion::class)->orderByDesc('version');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'owner_staff_id');
    }

    public function isReviewDue(?int $days = null): bool
    {
        if (! $this->review_due_on) {
            return false;
        }

        return $days === null
            ? $this->review_due_on->isPast()
            : $this->review_due_on->lessThanOrEqualTo(today()->addDays($days));
    }
}
