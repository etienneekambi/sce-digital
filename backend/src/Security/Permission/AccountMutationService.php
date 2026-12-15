<?php
declare(strict_types=1);
namespace App\Security\Permission;

use App\Enum\UserRole;
use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Doctrine\DBAL\Connection;

/** Internal account writer. All writes and audit share the permission transaction. */
final class AccountMutationService
{
    public function __construct(private readonly Connection $db, private readonly PermissionTransaction $transaction, private readonly UserPasswordHasherInterface $passwordHasher) {}

    public function changeRoles(int $actorId, int $userId, array $roles): array
    {
        return $this->mutate($actorId, $userId, 'change_roles', $roles, null);
    }

    public function setActive(int $actorId, int $userId, bool $active): array
    {
        return $this->mutate($actorId, $userId, $active ? 'activate' : 'deactivate', null, $active);
    }

    public function deleteAccount(int $actorId, int $userId): array
    {
        return $this->mutate($actorId, $userId, 'delete', null, null);
    }

    public function resetPassword(int $actorId, int $userId): array
    {
        // Do not disclose a secret while an outer transaction can still roll back.
        if ($this->db->isTransactionActive()) {
            throw new PermissionUnavailable('Password reset requires a top-level transaction.');
        }
        return $this->mutate($actorId, $userId, 'reset_password', null, null);
    }

    private static function normalize(array $roles): array
    {
        if (!array_is_list($roles) || count($roles) > count(UserRole::cases()) + 1) {
            throw new PermissionAdministrationError(422, 'Rôles invalides.');
        }
        foreach ($roles as $role) {
            if (!is_string($role) || ($role !== 'ROLE_USER' && UserRole::tryFrom($role) === null)) {
                throw new PermissionAdministrationError(422, 'Rôle invalide.');
            }
        }
        $roles = array_values(array_unique(array_diff($roles, ['ROLE_USER'])));
        sort($roles, SORT_STRING);
        return $roles;
    }

    private static function storedRoles(array $row): array
    {
        return StoredRoles::decode($row['roles']);
    }

    private static function state(array $row): array
    {
        return ['userId' => (int)$row['id'], 'roles' => self::storedRoles($row),
            'active' => (int)$row['is_active'] === 1, 'mustChangePassword' => (int)$row['must_change_password'] === 1];
    }

    private function mutate(int $actorId, int $userId, string $operation, ?array $roles, ?bool $active): array
    {
        return $this->transaction->run(function (array $catalog, array $users, array $grants, array $effects) use ($actorId, $userId, $operation, $roles, $active): array {
            $actorPermissions = LockedPermissionResolver::effective($actorId, $catalog, $users, $grants, $effects);
            if (!in_array('user.manage', $actorPermissions, true)) throw new PermissionAdministrationError(403, 'Permission insuffisante.');
            if (!isset($users[$userId])) throw new PermissionAdministrationError(404, 'Utilisateur inconnu.');
            $target = $users[$userId];
            $before = self::state($target);
            $proposed = $roles === null ? $before['roles'] : self::normalize($roles);
            AccountMutationPolicy::authorize($operation, $actorPermissions, $before['roles'], $proposed);

            // Evaluate potential privileges even for disabled accounts or pending password changes.
            // Protect non-employee roles and individual grants beyond ordinary employee permissions.
            if ($operation !== 'change_roles') {
                $potential = $users;
                $potential[$userId]['is_active'] = 1;
                $potential[$userId]['deleted_at'] = null;
                $potential[$userId]['must_change_password'] = 0;
                $targetPermissions = LockedPermissionResolver::effective($userId, $catalog, $potential, $grants, $effects);
                $ordinary = ['dashboard.view', 'request.create', 'request.view.own', 'archive.view', 'profile.manage'];
                $privileged = array_diff($before['roles'], [UserRole::EMPLOYEE->value]) !== []
                    || array_diff($targetPermissions, $ordinary) !== [];
                if ($privileged && !in_array('permission.manage', $actorPermissions, true)) {
                    throw new PermissionAdministrationError(403, 'Permission insuffisante.');
                }
            }
            if ($operation === 'delete' && $actorId === $userId) {
                throw new PermissionAdministrationError(409, 'Autosuppression interdite.');
            }
            if ($target['deleted_at'] !== null) {
                if ($operation === 'delete') return $before + ['deletedAt' => $target['deleted_at'], 'deletedBy' => (int)$target['deleted_by'], 'changed' => false];
                throw new PermissionAdministrationError(409, 'Compte supprimé.');
            }
            if (in_array($operation, ['deactivate', 'delete'], true) && (
                $this->db->fetchOne('SELECT id FROM department WHERE head_id=? LIMIT 1', [$userId]) ||
                $this->db->fetchOne('SELECT id FROM project WHERE manager_id=? LIMIT 1', [$userId])
            )) throw new PermissionAdministrationError(409, 'Retirez ou transférez les responsabilités de département et de projet avant cette opération.');
            $next = $target;
            $temporaryPassword = null;
            $changes = [];
            if ($roles !== null && $proposed !== $before['roles']) {
                $next['roles'] = $changes['roles'] = json_encode($proposed, JSON_THROW_ON_ERROR);
            }
            if ($active !== null && $active !== $before['active']) {
                $next['is_active'] = $changes['is_active'] = (int)$active;
            }
            if ($operation === 'delete') {
                $before += ['deletedAt' => null, 'deletedBy' => null];
                $next['deleted_at'] = $changes['deleted_at'] = gmdate('Y-m-d H:i:s');
                $next['deleted_by'] = $changes['deleted_by'] = $actorId;
                $next['is_active'] = $changes['is_active'] = 0;
            }
            if ($operation === 'reset_password') {
                $next['must_change_password'] = $changes['must_change_password'] = 1;
            }
            if (isset($changes['is_active']) || $operation === 'reset_password') {
                $version = (int)$target['security_version'];
                if ($version < 1 || $version >= 2147483647) throw new PermissionUnavailable('Invalid security version.');
                $next['security_version'] = $changes['security_version'] = $version + 1;
            }
            if ($changes === []) return $before + ['changed' => false];
            $users[$userId] = $next;
            EffectiveAdministratorGuard::preserve($catalog, $users, $grants, $effects);
            if ($operation === 'reset_password') {
                $temporaryPassword = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
                $changes['password'] = $this->passwordHasher->hashPassword(new User(), $temporaryPassword);
            }
            $after = self::state($next);
            if ($operation === 'delete') $after += ['deletedAt' => $next['deleted_at'], 'deletedBy' => $actorId];
            $changes['updated_at'] = gmdate('Y-m-d H:i:s');
            $this->db->update('app_user', $changes, ['id' => $userId]);
            PermissionRevision::advance($this->db);
            $this->db->insert('permission_audit_log', [
                'actor_id' => $actorId, 'target' => 'user:'.$userId,
                'action' => match ($operation) {
                    'change_roles' => 'ACCOUNT_ROLES_UPDATE',
                    'activate' => 'ACCOUNT_ACTIVATE',
                    'deactivate' => 'ACCOUNT_DEACTIVATE',
                    'delete' => 'ACCOUNT_DELETE',
                    'reset_password' => 'ACCOUNT_PASSWORD_RESET',
                },
                'before_state' => json_encode($before, JSON_THROW_ON_ERROR),
                'after_state' => json_encode($after, JSON_THROW_ON_ERROR),
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            return $after + ['changed' => true] + ($temporaryPassword === null ? [] : ['temporaryPassword' => $temporaryPassword]);
        });
    }
}
