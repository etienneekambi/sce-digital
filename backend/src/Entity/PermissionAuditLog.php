<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Repository\PermissionAuditLogRepository;
use Doctrine\DBAL\Types\Types;

#[ORM\Entity(repositoryClass: PermissionAuditLogRepository::class)]
#[ORM\Table(name: 'permission_audit_log')]
#[ORM\Index(name: 'idx_pal_created', columns: ['created_at'])]
class PermissionAuditLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $actorId;
    #[ORM\Column(length: 80)]
    private string $target;
    #[ORM\Column(length: 80)]
    private string $action;
    #[ORM\Column(type: Types::JSON)]
    private array $beforeState;
    #[ORM\Column(type: Types::JSON)]
    private array $afterState;
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(int $actorId, string $target, string $action, array $beforeState, array $afterState)
    {
        $this->actorId = $actorId;
        $this->target = $target;
        $this->action = $action;
        $this->beforeState = $beforeState;
        $this->afterState = $afterState;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int { return $this->id; }
    public function getActorId(): int { return $this->actorId; }
    public function getTarget(): string { return $this->target; }
    public function getAction(): string { return $this->action; }
    public function getBeforeState(): array { return $this->beforeState; }
    public function getAfterState(): array { return $this->afterState; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
