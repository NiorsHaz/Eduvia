<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionRule extends Model
{
    use BelongsToSchool;

    public $timestamps = false;

    protected $guarded = ['school_id'];

    protected $casts = [
        'condition' => 'array',
        'requires_human_confirmation' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function ruleSet(): BelongsTo
    {
        return $this->belongsTo(PromotionRuleSet::class);
    }
}
