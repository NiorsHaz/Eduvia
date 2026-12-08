<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class NumberSeriesCounter extends Model
{
    use BelongsToSchool;

    protected $guarded = ['school_id'];

    public $timestamps = false;
}
