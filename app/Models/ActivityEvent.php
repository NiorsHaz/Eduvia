<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivityEvent extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['planned', 'ready', 'held', 'cancelled'];

    public const TRANSPORT = ['bus', 'walk', 'parent', 'public', 'none'];

    protected $guarded = ['school_id'];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'consents_required' => 'boolean',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function riskAssessmentDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'risk_assessment_document_id');
    }

    public function consents(): HasMany
    {
        return $this->hasMany(ActivityConsent::class, 'event_id');
    }
}
