<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Message extends Model
{
    use BelongsToSchool;
    use SoftDeletes;

    public const STATUSES = ['queued', 'sent', 'failed'];

    protected $guarded = ['school_id'];

    protected $casts = [
        'sent_at' => 'datetime',
        'attempts' => 'integer',
    ];

    public function related(): MorphTo
    {
        return $this->morphTo();
    }
}
