<?php

declare(strict_types=1);

namespace App\Enum;

enum UserRole: string
{
    case ADMIN = 'ROLE_ADMIN';
    case DG = 'ROLE_DG';
    case DO = 'ROLE_DO';
    case DEPARTMENT_HEAD = 'ROLE_DEPARTMENT_HEAD';
    case ASSISTANT = 'ROLE_ASSISTANT';
    case ACCOUNTANT = 'ROLE_ACCOUNTANT';
    case EMPLOYEE = 'ROLE_EMPLOYEE';
}
