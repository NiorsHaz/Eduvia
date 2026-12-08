<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DisciplineCategory extends Model
{
    use BelongsToSchool;

    protected $guarded = ['school_id'];

    protected $casts = [
        'allowed_consequences' => 'array',
        'is_active' => 'boolean',
        'severity' => 'integer',
    ];

    public function incidents(): HasMany
    {
        return $this->hasMany(DisciplineIncident::class);
    }
}
