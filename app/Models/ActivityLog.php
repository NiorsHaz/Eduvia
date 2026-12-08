<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * Tenant-scoped audit activity. Wraps Spatie's activity model so every
 * audit row carries (and is scoped by) a school_id.
 */
class ActivityLog extends SpatieActivity
{
    use BelongsToSchool;

    public $guarded = ['school_id'];
}
