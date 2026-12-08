<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Assignment extends Model
{
    use BelongsToSchool;

    protected $guarded = ['school_id'];
}
