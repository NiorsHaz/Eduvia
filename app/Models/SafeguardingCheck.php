<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SafeguardingCheck extends Model
{
    public const TYPES = ['criminal_record', 'child_protection', 'references', 'qualification'];

    /** No member of staff may work with children before these are on file. */
    public const MANDATORY = ['criminal_record', 'child_protection'];

    protected $guarded = [];

    protected $casts = [
        'checked_on' => 'date',
        'expires_on' => 'date',
    ];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}
