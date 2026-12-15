<?php
declare(strict_types=1);
namespace App\Security\Permission;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

/** Common write protocol. The callback must complete all writes and audit before returning. */
final class PermissionTransaction
{
    public function __construct(private readonly Connection $db) {}

    public function run(callable $operation): mixed
    {
        try {
            return $this->db->transactional(function () use ($operation) {
                $catalog = $this->db->fetchAllKeyValue('SELECT code, id FROM permission ORDER BY id FOR UPDATE');
                if (!isset($catalog['permission.manage'], $catalog['user.manage'])) throw new PermissionUnavailable('Missing administration permission.');
                $users = [];
                foreach ($this->db->fetchAllAssociative('SELECT id, roles, is_active, must_change_password, deleted_at, deleted_by, security_version FROM app_user ORDER BY id FOR UPDATE') as $row) $users[(int)$row['id']] = $row;
                $grants = [];
                foreach ($this->db->fetchAllAssociative('SELECT rp.role, p.code FROM role_permission rp JOIN permission p ON p.id = rp.permission_id ORDER BY p.code FOR UPDATE') as $row) $grants[$row['role']][$row['code']] = true;
                $effects = [];
                foreach ($this->db->fetchAllAssociative('SELECT up.user_id, p.code, up.effect FROM user_permission up JOIN permission p ON p.id = up.permission_id ORDER BY up.user_id, p.code FOR UPDATE') as $row) $effects[(int)$row['user_id']][$row['code']] = $row['effect'];
                return $operation($catalog, $users, $grants, $effects);
            });
        } catch (Exception $e) {
            throw new PermissionUnavailable('Permission administration unavailable.', 0, $e);
        }
    }
}
