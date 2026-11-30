<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DisciplineCategory extends Model
{
    protected $guarded = [];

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
