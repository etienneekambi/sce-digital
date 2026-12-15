<?php
declare(strict_types=1);
namespace App\Security\Permission;

use App\Enum\UserRole;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

final class RolePermissionAdministration
{
    public function __construct(private readonly Connection $db) {}

    public function catalog(int $actorId): array
    {
        return (new PermissionTransaction($this->db))->run(function ($catalog, $users, $grants, $effects) use ($actorId) {
            $this->authorizeRead($actorId, $catalog, $users, $grants, $effects);
            return $this->db->fetchAllAssociative('SELECT code, label, category FROM permission ORDER BY category, code');
        });
    }

    private function authorizeRead(int $actorId, array $catalog, array $users, array $grants, array $effects): void
    {
        if (!in_array('permission.manage', LockedPermissionResolver::effective($actorId, $catalog, $users, $grants, $effects), true)) throw new PermissionAdministrationError(403, 'Permission insuffisante.');
    }

    public static function version(array $codes): string
    {
        sort($codes, SORT_STRING);
        return hash('sha256', json_encode($codes, JSON_THROW_ON_ERROR));
    }

    private function state(array $codes, string $revision): array
    {
        sort($codes, SORT_STRING);
        return ['permissions' => $codes, 'version' => hash('sha256', $revision.':'.self::version($codes))];
    }

    public function roles(int $actorId): array
    {
        return (new PermissionTransaction($this->db))->run(function ($catalog, $users, $grants, $effects) use ($actorId) {
            $this->authorizeRead($actorId, $catalog, $users, $grants, $effects);
            $roles = [];
            foreach (UserRole::cases() as $role) $roles[$role->value] = [];
            foreach ($this->db->fetchAllAssociative('SELECT rp.role, p.code FROM role_permission rp JOIN permission p ON p.id = rp.permission_id ORDER BY p.code') as $row) {
                if (isset($roles[$row['role']])) $roles[$row['role']][] = $row['code'];
            }
             $revision = PermissionRevision::read($this->db);
            return array_map(fn(array $codes) => $this->state($codes, $revision), $roles);
        });
    }

    public function replace(int $actorId, string $role, array $codes, string $version, bool $restore = false): array
    {
        if (UserRole::tryFrom($role) === null) throw new PermissionAdministrationError(404, 'Rôle inconnu.');
        if (!array_is_list($codes) || count($codes) > 100 || !preg_match('/^[a-f0-9]{64}$/D', $version)) throw new PermissionAdministrationError(400, 'Requête invalide.');
        foreach ($codes as $code) if (!is_string($code) || strlen($code) > 80) throw new PermissionAdministrationError(400, 'Permission invalide.');
        if (count(array_unique($codes)) !== count($codes)) throw new PermissionAdministrationError(400, 'Permissions dupliquées.');
        sort($codes, SORT_STRING);
        return (new PermissionTransaction($this->db))->run(function ($catalog, $users, $grants, $allEffects) use ($actorId, $role, $codes, $version, $restore) {
            $before = array_keys($grants[$role] ?? []);
            EffectiveAdministratorGuard::authorize($actorId, $catalog, $users, $grants, $allEffects);
            $revision = PermissionRevision::read($this->db);
            foreach ($codes as $code) {
                if (!isset($catalog[$code])) throw new PermissionAdministrationError(422, 'Permission inconnue.');
                if (!PermissionPolicy::eligible($code, [$role])) throw new PermissionAdministrationError(422, 'Permission incompatible avec ce rôle.');
            }
            sort($before, SORT_STRING);
            if (!hash_equals($this->state($before, $revision)['version'], $version)) throw new PermissionAdministrationError(409, 'Droits modifiés depuis leur lecture.');
            if ($before === $codes) return $this->state($codes, $revision) + ['changed' => false];
            $futureGrants = $grants;
            $futureGrants[$role] = array_fill_keys($codes, true);
            EffectiveAdministratorGuard::preserve($catalog, $users, $futureGrants, $allEffects);
            foreach (array_diff($before, $codes) as $code) $this->db->delete('role_permission', ['role' => $role, 'permission_id' => $catalog[$code]]);
            foreach (array_diff($codes, $before) as $code) $this->db->insert('role_permission', ['role' => $role, 'permission_id' => $catalog[$code]]);
            $this->db->insert('permission_audit_log', ['actor_id' => $actorId, 'target' => 'role:'.$role, 'action' => $restore ? 'ROLE_PERMISSION_RESTORE' : 'ROLE_PERMISSION_UPDATE', 'before_state' => json_encode($before, JSON_THROW_ON_ERROR), 'after_state' => json_encode($codes, JSON_THROW_ON_ERROR), 'created_at' => gmdate('Y-m-d H:i:s')]);
            return $this->state($codes, PermissionRevision::advance($this->db)) + ['changed' => true];
        });
    }
}
