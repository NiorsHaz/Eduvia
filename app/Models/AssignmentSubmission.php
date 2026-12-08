<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AssignmentSubmission extends Model
{
    use BelongsToSchool;

    protected $guarded = ['school_id'];
}
