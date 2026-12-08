<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ReminderLog extends Model
{
    use BelongsToSchool;

    protected $table = 'reminder_log';

    protected $guarded = ['school_id'];

    public $timestamps = false;
}
