<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PermissionAuditLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PermissionAuditLog> */
final class PermissionAuditLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PermissionAuditLog::class);
    }
}
