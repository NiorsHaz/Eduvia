<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person's membership of one school. A user row is global; belonging to a
 * school is this row, not a column on `users`.
 */
class SchoolMembership extends Model
{
    protected $table = 'school_user';

    protected $guarded = [];

    protected $casts = [
        'joined_at' => 'datetime',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
