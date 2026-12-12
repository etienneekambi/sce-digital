<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Repository\UserPermissionRepository;
use App\Enum\PermissionEffect;

#[ORM\Entity(repositoryClass: UserPermissionRepository::class)]
#[ORM\Table(name: 'user_permission')]
#[ORM\UniqueConstraint(name: 'uniq_user_permission', columns: ['user_id', 'permission_id'])]
#[ORM\Index(name: 'idx_up_user', columns: ['user_id'])]
#[ORM\Index(name: 'idx_up_permission', columns: ['permission_id'])]
class UserPermission
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;
    #[ORM\ManyToOne(targetEntity: Permission::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Permission $permission;
    #[ORM\Column(length: 5, enumType: PermissionEffect::class)]
    private PermissionEffect $effect;

    public function __construct(User $user, Permission $permission, PermissionEffect $effect)
    {
        $this->user = $user;
        $this->permission = $permission;
        $this->effect = $effect;
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getPermission(): Permission { return $this->permission; }
    public function getEffect(): PermissionEffect { return $this->effect; }
    public function setEffect(PermissionEffect $effect): self { $this->effect = $effect; return $this; }
}
