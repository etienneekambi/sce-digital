<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Repository\RolePermissionRepository;
use App\Enum\UserRole;

#[ORM\Entity(repositoryClass: RolePermissionRepository::class)]
#[ORM\Table(name: 'role_permission')]
#[ORM\UniqueConstraint(name: 'uniq_role_permission', columns: ['role', 'permission_id'])]
#[ORM\Index(name: 'idx_rp_permission', columns: ['permission_id'])]
class RolePermission
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 40, enumType: UserRole::class)]
    private UserRole $role;
    #[ORM\ManyToOne(targetEntity: Permission::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Permission $permission;

    public function __construct(UserRole $role, Permission $permission)
    {
        $this->role = $role;
        $this->permission = $permission;
    }

    public function getId(): ?int { return $this->id; }
    public function getRole(): UserRole { return $this->role; }
    public function getPermission(): Permission { return $this->permission; }
}
