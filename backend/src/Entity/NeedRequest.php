<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
use App\Enum\NeedRequestStatus;
use App\Repository\NeedRequestRepository;
#[\Symfony\Component\DependencyInjection\Attribute\Exclude]
#[ORM\Entity(repositoryClass: NeedRequestRepository::class)]
#[ORM\Table(name: 'need_request')]
class NeedRequest {
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 24, nullable: true, unique: true)]
    private ?string $reference = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: "requester_id", nullable: false, onDelete: "RESTRICT")]
    private User $requester;

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(name: "department_id", nullable: false, onDelete: "RESTRICT")]
    private Department $department;

    #[ORM\ManyToOne(targetEntity: Project::class)]
    #[ORM\JoinColumn(name: "project_id", nullable: false, onDelete: "RESTRICT")]
    private Project $project;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: "project_manager_id", nullable: true, onDelete: "RESTRICT")]
    private ?User $projectManager = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: "beneficiary_user_id", nullable: true, onDelete: "RESTRICT")]
    private ?User $beneficiaryUser = null;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $projectManagerName = null;

    #[ORM\Column(length: 200)]
    private string $beneficiary;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $accountingCode = null;

    #[ORM\Column(length: 32, enumType: NeedRequestStatus::class)]
    private NeedRequestStatus $status = NeedRequestStatus::DRAFT;

    #[ORM\Column(type: "decimal", precision: 18, scale: 2)]
    private string $knownTotal = "0.00";

    #[ORM\Column]
    private bool $amountComplete = false;

    #[ORM\Column(nullable: true)]
    private ?array $snapshot = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $submittedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;

    #[ORM\Version]
    #[ORM\Column(type: "integer", options: ["default" => 1])]
    private int $version = 1;

    public function __construct(User $requester, Department $department, Project $project, string $beneficiary, ?User $beneficiaryUser = null, ?string $manualManager = null) {
        $this->requester=$requester; $this->department=$department; $this->project=$project;
        $this->beneficiary=trim($beneficiary); $this->beneficiaryUser=$beneficiaryUser;
        $this->projectManager=$project->getManager();
        $this->projectManagerName=$this->projectManager ? trim($this->projectManager->getFirstName().' '.$this->projectManager->getLastName()) : ($manualManager === null ? null : trim($manualManager));
        if ($this->beneficiary === '' || mb_strlen($this->beneficiary)>200 || mb_strlen($this->projectManagerName ?? '')>200) throw new \InvalidArgumentException('Invalid beneficiary or manager');
        $this->createdAt=$this->updatedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function assertDraft(): void { if ($this->status !== NeedRequestStatus::DRAFT) throw new \LogicException('Request is not a draft'); }
    public function recordSubmission(string $reference, array $snapshot, string $knownTotal, bool $complete, \DateTimeImmutable $now): void {
        $this->assertDraft();
        if (!preg_match('/^DB-[0-9]{4}-[0-9]{6}$/D',$reference) || $snapshot === [] || !preg_match('/^[0-9]{1,16}\.[0-9]{2}$/D',$knownTotal)) throw new \InvalidArgumentException('Invalid submission');
        $this->reference=$reference; $this->snapshot=$snapshot; $this->knownTotal=$knownTotal; $this->amountComplete=$complete;
        $this->submittedAt=$this->updatedAt=$now; $this->status=NeedRequestStatus::SUBMITTED;
    }

    public function getId(): ?int { return $this->id; }
    public function getReference(): ?string { return $this->reference; }
    public function getRequester(): User { return $this->requester; }
    public function getDepartment(): Department { return $this->department; }
    public function getProject(): Project { return $this->project; }
    public function getProjectManager(): ?User { return $this->projectManager; }
    public function getBeneficiaryUser(): ?User { return $this->beneficiaryUser; }
    public function getProjectManagerName(): ?string { return $this->projectManagerName; }
    public function getBeneficiary(): string { return $this->beneficiary; }
    public function getAccountingCode(): ?string { return $this->accountingCode; }
    public function getStatus(): NeedRequestStatus { return $this->status; }
    public function getKnownTotal(): string { return $this->knownTotal; }
    public function getAmountComplete(): bool { return $this->amountComplete; }
    public function getSnapshot(): ?array { return $this->snapshot; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function getSubmittedAt(): ?\DateTimeImmutable { return $this->submittedAt; }
    public function getProcessedAt(): ?\DateTimeImmutable { return $this->processedAt; }
    public function getVersion(): int { return $this->version; }
}
