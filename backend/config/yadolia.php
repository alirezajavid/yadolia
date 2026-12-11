<?php

declare(strict_types=1);

return [
    'origins' => [
        'admin' => env('YADOLIA_ADMIN_ORIGIN'),
        'manager' => env('YADOLIA_MANAGER_ORIGIN'),
        'teacher' => env('YADOLIA_TEACHER_ORIGIN'),
        'student' => env('YADOLIA_STUDENT_ORIGIN'),
        'parent' => env('YADOLIA_PARENT_ORIGIN'),
        'public' => env('YADOLIA_PUBLIC_ORIGIN'),
    ],
    'initial_manager_password' => env('YADOLIA_INITIAL_MANAGER_PASSWORD'),
    'student_link_days' => (int) env('YADOLIA_STUDENT_LINK_DAYS', 30),
];
