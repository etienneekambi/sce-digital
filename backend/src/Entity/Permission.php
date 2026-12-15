<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Repository\PermissionRepository;

#[ORM\Entity(repositoryClass: PermissionRepository::class)]
#[ORM\Table(name: 'permission')]
#[ORM\UniqueConstraint(name: 'uniq_permission_code', columns: ['code'])]
class Permission
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    private string $code;
    #[ORM\Column(length: 180)]
    private string $label;
    #[ORM\Column(length: 40)]
    private string $category;

    #[ORM\Column(type: "bigint", options: ["default" => 0])]
    private int $revision = 0;

    public function __construct(string $code, string $label, string $category)
    {
        $this->code = $code;
        $this->label = $label;
        $this->category = $category;
    }

    public function getId(): ?int { return $this->id; }
    public function getCode(): string { return $this->code; }
    public function getLabel(): string { return $this->label; }
    public function getCategory(): string { return $this->category; }
}
