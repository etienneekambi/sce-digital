<?php
declare(strict_types=1);
namespace App\Security\Permission;

use App\Enum\UserRole;

final class PermissionPolicy
{
    public static function eligible(string $code, array $roles): bool
    {
        $has = static fn(UserRole $role): bool => in_array($role->value, $roles, true);
        $director = $has(UserRole::DG) || $has(UserRole::DO);
        return match ($code) {
            'request.create' => !$director,
            'request.override' => $has(UserRole::DG),
            'instruction.view', 'instruction.execute' => $has(UserRole::ASSISTANT) && !$director,
            'permission.manage' => $has(UserRole::ADMIN),
            default => true,
        };
    }
}
