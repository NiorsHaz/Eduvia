<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class CalendarPeriod extends Model
{
    use BelongsToSchool;

    public $timestamps = false;

    protected $guarded = ['school_id'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'created_at' => 'datetime',
    ];
}
