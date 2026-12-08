<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use BelongsToSchool;

    protected $guarded = ['school_id'];

    public $timestamps = false;

    protected $casts = [
        'issue_date' => 'date',
        'due_date' => 'date',
        'created_at' => 'datetime',
    ];
}
