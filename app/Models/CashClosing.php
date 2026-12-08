<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class CashClosing extends Model
{
    use BelongsToSchool;

    public $timestamps = false;

    protected $guarded = ['school_id'];

    protected $casts = [
        'closing_date' => 'date',
        'closed_at' => 'datetime',
        'expected_amount' => 'integer',
        'counted_amount' => 'integer',
        'difference' => 'integer',
    ];
}
