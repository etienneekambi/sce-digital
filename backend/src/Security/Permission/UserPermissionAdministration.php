<?php
declare(strict_types=1);
namespace App\Security\Permission;

use App\Enum\UserRole;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

final class UserPermissionAdministration
{
    public function __construct(private readonly Connection $db) {}

    private function execute(callable $operation): mixed
    {
        try { return $operation(); }
        catch (Exception $e) { throw new PermissionUnavailable('Permission administration unavailable.', 0, $e); }
    }

    private static function roles(array $user): array
    {
        return StoredRoles::decode($user['roles']);
    }

    private static function enabled(array $user): bool
    {
        return ($user['deleted_at'] ?? null) === null && (int)$user['is_active'] === 1 && (int)$user['must_change_password'] === 0;
    }

    private static function authorizeRead(int $actorId, array $catalog, array $users, array $grants, array $effects): void
    {
        if (!in_array('permission.manage', LockedPermissionResolver::effective($actorId, $catalog, $users, $grants, $effects), true)) throw new PermissionAdministrationError(403, 'Permission insuffisante.');
    }

    private static function state(array $user, array $catalog, array $grants, array $effects, string $revision): array
    {
        $roles = self::roles($user);
        $permissions = [];
        ksort($catalog, SORT_STRING);
        foreach ($catalog as $code => $id) {
            $inherited = false;
            foreach ($roles as $role) if (isset($grants[$role][$code])) $inherited = true;
            $effect = $effects[$code] ?? null;
            $eligible = PermissionPolicy::eligible($code, $roles);
            $permissions[] = ['code' => $code, 'inherited' => $inherited, 'exception' => $effect,
                'effective' => self::enabled($user) && $eligible && ($effect === 'ALLOW' || ($effect === null && $inherited)),
                'editable' => $eligible && ($user['deleted_at'] ?? null) === null];
        }
        $state = ['userId' => (int)$user['id'], 'roles' => $roles, 'active' => (int)$user['is_active'] === 1,
            'mustChangePassword' => (int)$user['must_change_password'] === 1, 'permissions' => $permissions];
        return $state + ['version' => hash('sha256', $revision.':'.json_encode($state, JSON_THROW_ON_ERROR))];
    }

    public function users(int $actorId): array
    {
        return (new PermissionTransaction($this->db))->run(function ($catalog, $users, $grants, $effects) use ($actorId) {
            self::authorizeRead($actorId, $catalog, $users, $grants, $effects);
            $result = [];
            foreach ($this->db->fetchAllAssociative('SELECT id, first_name, last_name, email, job_title FROM app_user WHERE deleted_at IS NULL ORDER BY last_name, first_name, id FOR UPDATE') as $row) {
                $id = (int)$row['id'];
                $user = $users[$id];
                $result[] = ['id' => $id, 'firstName' => $row['first_name'], 'lastName' => $row['last_name'],
                    'email' => $row['email'], 'jobTitle' => $row['job_title'], 'roles' => self::roles($user),
                    'active' => (int)$user['is_active'] === 1, 'mustChangePassword' => (int)$user['must_change_password'] === 1];
            }
            return $result;
        });
    }

    public function detail(int $actorId, int $userId): array
    {
        return (new PermissionTransaction($this->db))->run(function ($catalog, $users, $grants, $effects) use ($actorId, $userId) {
            self::authorizeRead($actorId, $catalog, $users, $grants, $effects);
            if (!isset($users[$userId])) throw new PermissionAdministrationError(404, 'Utilisateur inconnu.');
            return self::state($users[$userId], $catalog, $grants, $effects[$userId] ?? [], PermissionRevision::read($this->db));
        });
    }

    /** Full replacement; omitted codes inherit. Input is a list of {code,effect}. */
    public function replace(int $actorId, int $userId, array $exceptions, string $version, bool $restore = false): array
    {
        if (!array_is_list($exceptions) || count($exceptions) > 100 || !preg_match('/^[a-f0-9]{64}$/D', $version))
            throw new PermissionAdministrationError(400, 'Requête invalide.');
        $after = [];
        foreach ($exceptions as $item) {
            if (!is_array($item) || count($item) !== 2 || !is_string($item['code'] ?? null) || strlen($item['code']) > 80 || !in_array($item['effect'] ?? null, ['ALLOW', 'DENY'], true))
                throw new PermissionAdministrationError(400, 'Exception invalide.');
            if (isset($after[$item['code']])) throw new PermissionAdministrationError(400, 'Permissions dupliquées.');
            $after[$item['code']] = $item['effect'];
        }
        ksort($after, SORT_STRING);
        return (new PermissionTransaction($this->db))->run(function ($catalog, $users, $grants, $effects) use ($actorId, $userId, $after, $version, $restore) {
            EffectiveAdministratorGuard::authorize($actorId, $catalog, $users, $grants, $effects);
            if (!isset($users[$userId])) throw new PermissionAdministrationError(404, 'Utilisateur inconnu.');
            $user = $users[$userId];
            if (($user['deleted_at'] ?? null) !== null) throw new PermissionAdministrationError(409, 'Compte supprimé.');
            $before = $effects[$userId] ?? [];
            ksort($before, SORT_STRING);
            $state = self::state($user, $catalog, $grants, $before, PermissionRevision::read($this->db));
            if (!hash_equals($state['version'], $version)) throw new PermissionAdministrationError(409, 'Droits modifiés depuis leur lecture.');
            foreach ($after as $code => $effect) {
                if (!isset($catalog[$code])) throw new PermissionAdministrationError(422, 'Permission inconnue.');
                if (!PermissionPolicy::eligible($code, self::roles($user))) throw new PermissionAdministrationError(422, 'Permission incompatible avec les rôles.');
            }
            if ($before === $after) return $state + ['changed' => false];
            $effects[$userId] = $after;
            EffectiveAdministratorGuard::preserve($catalog, $users, $grants, $effects);
            foreach ($before as $code => $effect) if (!isset($after[$code])) $this->db->delete('user_permission', ['user_id' => $userId, 'permission_id' => $catalog[$code]]);
            foreach ($after as $code => $effect) {
                $key = ['user_id' => $userId, 'permission_id' => $catalog[$code]];
                if (!isset($before[$code])) $this->db->insert('user_permission', $key + ['effect' => $effect]);
                elseif ($before[$code] !== $effect) $this->db->update('user_permission', ['effect' => $effect], $key);
            }
            $this->db->insert('permission_audit_log', ['actor_id' => $actorId, 'target' => 'user:'.$userId, 'action' => $restore ? 'USER_PERMISSION_RESTORE' : 'USER_PERMISSION_UPDATE',
                'before_state' => json_encode((object)$before, JSON_THROW_ON_ERROR), 'after_state' => json_encode((object)$after, JSON_THROW_ON_ERROR), 'created_at' => gmdate('Y-m-d H:i:s')]);
            return self::state($user, $catalog, $grants, $after, PermissionRevision::advance($this->db)) + ['changed' => true];
        });
    }
}
