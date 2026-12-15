<?php
declare(strict_types=1);
namespace App\Security\Permission;
use App\Enum\UserRole;
final class StoredRoles
{
    public static function decode(string $json): array
    {
        try { $roles = json_decode($json, false, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new PermissionUnavailable('Invalid stored roles.', 0, $e); }
        if (!is_array($roles)) throw new PermissionUnavailable('Invalid stored roles.');
        return self::validate($roles);
    }
    public static function validate(array $roles): array
    {
        if (!array_is_list($roles)) throw new PermissionUnavailable('Invalid stored roles.');
        foreach ($roles as $role) {
            if (!is_string($role) || ($role !== 'ROLE_USER' && UserRole::tryFrom($role) === null)) throw new PermissionUnavailable('Invalid stored roles.');
        }
        $roles = array_values(array_unique(array_diff($roles, ['ROLE_USER'])));
        sort($roles, SORT_STRING);
        return $roles;
    }
}
