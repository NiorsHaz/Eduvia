<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportPlan extends Model
{
    use BelongsToSchool;

    protected $guarded = ['school_id'];

    protected $attributes = [
        'type' => 'iep',
        'status' => 'draft',
    ];

    protected $casts = [
        'started_on' => 'date:Y-m-d',
        'review_on' => 'date:Y-m-d',
    ];

    public const TYPES = ['iep', 'counselling', 'gifted', 'language', 'temporary'];

    public const STATUSES = ['draft', 'active', 'under_review', 'closed'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'owner_staff_id');
    }

    public function goals(): HasMany
    {
        return $this->hasMany(SupportGoal::class)->orderBy('id');
    }

    public function accommodations(): HasMany
    {
        return $this->hasMany(SupportAccommodation::class)->orderBy('id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** A review date is due once it falls on or before the horizon. */
    public function isReviewDue(?int $days = null): bool
    {
        if (! $this->review_on) {
            return false;
        }

        return $days === null
            ? $this->review_on->isPast()
            : $this->review_on->lessThanOrEqualTo(today()->addDays($days));
    }
}
