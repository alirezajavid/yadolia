<?php

declare(strict_types=1);

namespace App\Shared\Auth;

enum Role: string
{
    case Admin = 'admin';
    case Manager = 'manager';
    case Teacher = 'teacher';
    case Student = 'student';
    case Parent = 'parent';
}
