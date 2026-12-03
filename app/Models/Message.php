<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Message extends Model
{
    public const STATUSES = ['queued', 'sent', 'failed'];

    protected $guarded = [];

    protected $casts = [
        'sent_at' => 'datetime',
        'attempts' => 'integer',
    ];

    public function related(): MorphTo
    {
        return $this->morphTo();
    }
}
