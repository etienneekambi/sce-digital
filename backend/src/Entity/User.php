<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use App\Enum\UserRole;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: "app_user")]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ["email"]) ]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $email = '';

    #[ORM\Column(length: 255)]
    private string $password = '';

    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $firstName = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $lastName = '';

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 180)]
    private string $jobTitle = '';

    #[ORM\Column(length: 32)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 32)]
    private string $phonePrimary = '';

    #[ORM\Column(length: 32, nullable: true)]
    #[Assert\Length(max: 32)]
    private ?string $phoneSecondary = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $photoPath = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: "SET NULL")]
    private ?Department $department = null;

    #[ORM\Column]
    #[Assert\Range(min: 5, max: 120)]
    private int $sessionTimeout = 30;

    #[ORM\Column]
    private bool $mustChangePassword = true;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    #[ORM\Column]
    private bool $isActive = true;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    #[ORM\Column(nullable: true)]
    private ?int $deletedBy = null;

    #[ORM\Column(options: ['default' => 1])]
    private int $securityVersion = 1;

    public function getDeletedAt(): ?\DateTimeImmutable { return $this->deletedAt; }

    public function getDeletedBy(): ?int { return $this->deletedBy; }

    public function isDeleted(): bool { return $this->deletedAt !== null; }

    public function getSecurityVersion(): int { return $this->securityVersion; }

    public function __construct()
    {
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int { return $this->id; }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getEmail(): string { return $this->email; }

    public function setEmail(string $value): self
    {
        $this->email = mb_strtolower(trim($value));
        return $this;
    }

    public function getPassword(): string { return $this->password; }

    public function setPassword(string $value): self
    {
        $this->password = $value;
        return $this;
    }

    public function getRoles(): array
    {
        return [...\App\Security\Permission\StoredRoles::validate($this->roles), 'ROLE_USER'];
    }

    public function setRoles(array $roles): self
    {
        foreach ($roles as $role) {
            if (!is_string($role) || ($role !== 'ROLE_USER' && UserRole::tryFrom($role) === null)) {
                throw new \InvalidArgumentException('Unknown user role.');
            }
        }
        $this->roles = array_values(array_unique($roles));
        return $this;
    }

    public function getFirstName(): string { return $this->firstName; }

    public function setFirstName(string $value): self
    {
        $this->firstName = $value;
        return $this;
    }

    public function getLastName(): string { return $this->lastName; }

    public function setLastName(string $value): self
    {
        $this->lastName = $value;
        return $this;
    }

    public function getJobTitle(): string { return $this->jobTitle; }

    public function setJobTitle(string $value): self
    {
        $this->jobTitle = $value;
        return $this;
    }

    public function getPhonePrimary(): string { return $this->phonePrimary; }

    public function setPhonePrimary(string $value): self
    {
        $this->phonePrimary = $value;
        return $this;
    }

    public function getPhoneSecondary(): ?string { return $this->phoneSecondary; }

    public function setPhoneSecondary(?string $value): self
    {
        $this->phoneSecondary = $value;
        return $this;
    }

    public function getPhotoPath(): ?string { return $this->photoPath; }

    public function setPhotoPath(?string $value): self
    {
        $this->photoPath = $value;
        return $this;
    }

    public function getDepartment(): ?Department { return $this->department; }

    public function setDepartment(?Department $value): self
    {
        $this->department = $value;
        return $this;
    }

    public function getSessionTimeout(): int { return $this->sessionTimeout; }

    public function setSessionTimeout(int $value): self
    {
        $this->sessionTimeout = $value;
        return $this;
    }

    public function getMustChangePassword(): bool { return $this->mustChangePassword; }

    public function setMustChangePassword(bool $value): self
    {
        $this->mustChangePassword = $value;
        return $this;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable { return $this->lastLoginAt; }

    public function setLastLoginAt(?\DateTimeImmutable $value): self
    {
        $this->lastLoginAt = $value;
        return $this;
    }

    public function isActive(): bool { return $this->isActive; }

    public function setActive(bool $value): self
    {
        $this->isActive = $value;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    public function getUserIdentifier(): string { return $this->email; }

    public function eraseCredentials(): void {}
}
