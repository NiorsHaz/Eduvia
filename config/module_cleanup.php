<?php

use App\Models\Activity;
use App\Models\ActivityEvent;
use App\Models\ActivityMember;
use App\Models\Announcement;
use App\Models\Message;
use App\Models\MessageTemplate;

return [
    'modules' => [
        // Module => list of Eloquent models to soft-delete when the module is disabled.
        // Models must use SoftDeletes and have a school_id column.
        'activities' => [Activity::class, ActivityEvent::class, ActivityMember::class],
        'comms' => [Announcement::class, Message::class, MessageTemplate::class],
    ],
];
