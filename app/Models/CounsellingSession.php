<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CounsellingSession extends Model
{
    protected $guarded = [];

    protected $casts = [
        'held_at' => 'date:Y-m-d',
        'follow_up_on' => 'date:Y-m-d',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function counsellor(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'counsellor_staff_id');
    }
}
