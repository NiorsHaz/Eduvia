<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EquityFlag extends Model
{
    public const TYPES = [
        'support_needs' => 'Besoins éducatifs particuliers',
        'disability' => 'Handicap',
        'language' => 'Langue maternelle autre',
        'financial_hardship' => 'Difficultés financières',
    ];

    protected $guarded = [];

    protected $casts = [
        'confidential' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
