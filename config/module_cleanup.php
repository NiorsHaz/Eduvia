<?php

use App\Models\Activity;
use App\Models\ActivityEvent;
use App\Models\ActivityMember;
use App\Models\Announcement;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Staff;
use App\Models\Student;

return [
    'modules' => [
        'core' => [],
        'people' => [Student::class, Guardian::class, Staff::class],
        'attendance' => [],
        'portal' => [],
        'admin' => [],
        'academics' => [Classroom::class, Assessment::class],
        'finance' => [],
        'comms' => [Announcement::class, Message::class, MessageTemplate::class],
        'support' => [],
        'facilities' => [],
        'safety' => [],
        'activities' => [Activity::class, ActivityEvent::class, ActivityMember::class],
        'strategy' => [],
        'equity' => [],
        'discipline' => [],
        'compliance' => [],
        'settings' => [],
    ],
];
