<?php

declare(strict_types=1);

return [
    'paths' => ['api/v1/*'],
    'allowed_methods' => ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => array_values(array_filter([
        env('YADOLIA_ADMIN_ORIGIN'), env('YADOLIA_MANAGER_ORIGIN'), env('YADOLIA_TEACHER_ORIGIN'),
        env('YADOLIA_STUDENT_ORIGIN'), env('YADOLIA_PARENT_ORIGIN'), env('YADOLIA_PUBLIC_ORIGIN'),
    ])),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Content-Type', 'X-CSRF-TOKEN'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => true,
];
