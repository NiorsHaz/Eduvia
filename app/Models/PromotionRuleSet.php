<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PromotionRuleSet extends Model
{
    use BelongsToSchool;

    public $timestamps = false;

    protected $guarded = ['school_id'];

    public function rules(): HasMany
    {
        return $this->hasMany(PromotionRule::class, 'rule_set_id')->orderBy('priority');
    }
}
