<?php

use App\Models\Announcement;
use App\Models\Assessment;
use App\Models\Charge;
use App\Models\Classroom;
use App\Models\Expense;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\Student;

return [
    'modules' => [
        'people' => [Student::class, Guardian::class, Staff::class],
        'academics' => [Classroom::class, Assessment::class],
        'finance' => [Charge::class, Payment::class, Expense::class],
        'comms' => [Announcement::class, Message::class, MessageTemplate::class],
    ],
];
