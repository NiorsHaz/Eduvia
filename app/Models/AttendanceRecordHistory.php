<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AttendanceRecordHistory extends Model
{
    use BelongsToSchool;

    protected $table = 'attendance_record_history';

    protected $guarded = ['school_id'];

    public $timestamps = false;
}
