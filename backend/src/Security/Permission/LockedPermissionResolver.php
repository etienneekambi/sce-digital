<?php
declare(strict_types=1);
namespace App\Security\Permission;

use App\Enum\UserRole;

/** Resolve from the snapshot supplied by PermissionTransaction, never from session roles. */
final class LockedPermissionResolver
{
    public static function effective(int $actorId, array $catalog, array $users, array $grants, array $effects): array
    {
        $user = $users[$actorId] ?? null;
        if ($user === null || ($user['deleted_at'] ?? null) !== null || (int)$user['is_active'] !== 1 || (int)$user['must_change_password'] !== 0) return [];
        $roles = StoredRoles::decode($user['roles']);
        $result = [];
        foreach ($catalog as $code => $id) {
            if (!PermissionPolicy::eligible($code, $roles)) continue;
            $effect = $effects[$actorId][$code] ?? null;
            $inherited = false;
            foreach ($roles as $role) if (isset($grants[$role][$code])) $inherited = true;
            if ($effect === 'ALLOW' || ($effect === null && $inherited)) $result[] = $code;
        }
        sort($result, SORT_STRING);
        return $result;
    }
}
