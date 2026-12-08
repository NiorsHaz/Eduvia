<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class GradeHistory extends Model
{
    use BelongsToSchool;

    protected $table = 'grade_history';

    protected $guarded = ['school_id'];

    public $timestamps = false;
}
