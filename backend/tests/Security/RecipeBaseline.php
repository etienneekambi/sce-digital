<?php
declare(strict_types=1);
namespace App\Tests\Security;

/** Independent expected baseline after migration Version20261215120000. */
final class RecipeBaseline
{
    public const PERMISSIONS = 19;
    public const GRANTS = 48;
    public const COUNTS = [
        'permission' => self::PERMISSIONS,
        'role_permission' => self::GRANTS,
        'user_permission' => 0,
        'permission_audit_log' => 0,
        'app_user' => 0,
    ];
}
