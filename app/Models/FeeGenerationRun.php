<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class FeeGenerationRun extends Model
{
    use BelongsToSchool;

    protected $guarded = ['school_id'];

    public $timestamps = false;

    protected $casts = [
        'scope' => 'array',
        'created_at' => 'datetime',
    ];
}
