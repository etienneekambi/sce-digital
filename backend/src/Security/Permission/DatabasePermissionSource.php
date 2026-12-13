<?php
declare(strict_types=1);
namespace App\Security\Permission;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(id: PermissionSource::class)]
final class DatabasePermissionSource implements PermissionSource
{
    public function __construct(private readonly Connection $connection) {}

    public function grants(int $userId, array $roles): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT p.code, CASE WHEN EXISTS (SELECT 1 FROM role_permission rp WHERE rp.permission_id = p.id AND rp.role IN (?)) THEN 1 ELSE 0 END AS inherited, up.effect FROM permission p LEFT JOIN user_permission up ON up.permission_id = p.id AND up.user_id = ?',
            [$roles ?: ['ROLE_USER'], $userId],
            [ArrayParameterType::STRING, ParameterType::INTEGER]
        );
    }
}
