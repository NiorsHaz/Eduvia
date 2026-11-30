<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportAccommodation extends Model
{
    protected $guarded = [];

    protected $attributes = [
        'applies_to' => 'exams',
    ];

    public const TYPES = ['extended_time', 'reader', 'rest_breaks', 'assistive_tech', 'modified_material'];
    public const APPLIES_TO = ['exams', 'classwork', 'both'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SupportPlan::class, 'support_plan_id');
    }
}
