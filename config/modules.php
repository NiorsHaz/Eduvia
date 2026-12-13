<?php

use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Assessment;
use App\Models\Charge;
use App\Models\Classroom;
use App\Models\Expense;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\Student;

return [
    'modules' => [
        'core' => 'Core',
        'people' => 'People',
        'attendance' => 'Attendance',
        'portal' => 'Portal',
        'admin' => 'Administration',
        'academics' => 'Academics',
        'finance' => 'Finance',
        'comms' => 'Communications',
        'support' => 'Support',
        'facilities' => 'Facilities',
        'safety' => 'Safety',
        'activities' => 'Activities',
        'strategy' => 'Strategy',
        'equity' => 'Equity',
        'discipline' => 'Discipline',
        'compliance' => 'Compliance',
        'settings' => 'Settings',
    ],
    'settings_modules' => [
        'students' => 'people',
        'attendance' => 'attendance',
        'grading' => 'academics',
        'finance' => 'finance',
        'reportcard' => 'academics',
        'activities' => 'activities',
    ],
    'usage_models' => [
        'people' => [Student::class, Guardian::class, Staff::class],
        'academics' => [Classroom::class, Assessment::class],
        'finance' => [Charge::class, Payment::class, Expense::class],
        'comms' => [Announcement::class, Message::class],
        'activities' => [Activity::class],
    ],
];
