<?php

use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\Staff;
use App\Models\Student;

return [
    'modules' => [
        'people' => [Student::class, Guardian::class, Staff::class],
        'academics' => [Classroom::class, Assessment::class],
    ],
];
