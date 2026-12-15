<?php
declare(strict_types=1);
namespace App\Security\Permission;

/** All decisions use the same locked snapshot and effective permission resolver. */
final class EffectiveAdministratorGuard
{
    public static function isEffective(int $id, array $catalog, array $users, array $grants, array $effects): bool
    {
        $rights = LockedPermissionResolver::effective($id, $catalog, $users, $grants, $effects);
        return in_array('permission.manage', $rights, true) && in_array('user.manage', $rights, true);
    }
    public static function authorize(int $id, array $catalog, array $users, array $grants, array $effects): void
    {
        if (!self::isEffective($id, $catalog, $users, $grants, $effects)) throw new PermissionAdministrationError(403, 'Permission insuffisante.');
    }
    public static function preserve(array $catalog, array $users, array $grants, array $effects): void
    {
        foreach ($users as $id => $user) {
            if (self::isEffective((int)$id, $catalog, $users, $grants, $effects)) return;
        }
        throw new PermissionAdministrationError(409, 'Le dernier administrateur effectif doit être préservé.');
    }
}
