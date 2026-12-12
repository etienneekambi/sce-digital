<?php

declare(strict_types=1);

namespace App\Enum;

enum PermissionEffect: string
{
    case ALLOW = 'ALLOW';
    case DENY = 'DENY';
}
