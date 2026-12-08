<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class LoginHistory extends Model
{
    use BelongsToSchool;

    protected $table = 'login_history';

    protected $guarded = ['school_id'];

    public $timestamps = false;
}
