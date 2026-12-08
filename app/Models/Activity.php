<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activity extends Model
{
    use BelongsToSchool;

    public const TYPES = ['sport', 'club', 'trip', 'event'];

    protected $guarded = ['school_id'];

    protected $casts = [
        'is_active' => 'boolean',
        'capacity' => 'integer',
        'fee_amount' => 'integer',
    ];

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function advisor(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'advisor_staff_id');
    }

    public function charterDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'charter_document_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ActivityMember::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ActivityEvent::class)->orderBy('starts_at');
    }
}
