<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
use App\Enum\AbsenceRequestType;
use App\Enum\AbsenceRequestStatus;
use App\Repository\AbsenceRequestRepository;
#[\Symfony\Component\DependencyInjection\Attribute\Exclude]
#[ORM\Entity(repositoryClass: AbsenceRequestRepository::class)]
#[ORM\Table(name: 'absence_request')]
#[ORM\Index(name: 'idx_absence_owner_period', columns: ['requester_id','starts_at','ends_at'])]
#[ORM\Index(name: 'idx_absence_queue', columns: ['status','validation_step','submitted_at'])]
class AbsenceRequest {
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 24, unique: true)]
    private string $reference;
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'requester_id', nullable: false, onDelete: 'RESTRICT')]
    private User $requester;
    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(name: 'department_id', nullable: false, onDelete: 'RESTRICT')]
    private Department $department;
    #[ORM\Column(enumType: AbsenceRequestType::class, length: 8)]
    private AbsenceRequestType $type;
    #[ORM\Column(type: 'text')]
    private string $reason;
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $comment;
    #[ORM\Column(name: 'starts_at')]
    private \DateTimeImmutable $startsAt;
    #[ORM\Column(name: 'ends_at')]
    private \DateTimeImmutable $endsAt;
    #[ORM\Column]
    private \DateTimeImmutable $resumeAt;
    #[ORM\Column(nullable: true)]
    private ?int $workingDays;
    #[ORM\Column(nullable: true)]
    private ?int $durationMinutes;
    #[ORM\Column(enumType: AbsenceRequestStatus::class, length: 32)]
    private AbsenceRequestStatus $status = AbsenceRequestStatus::SUBMITTED;
    #[ORM\Column(name: 'validation_step')]
    private int $validationStep = 1;
    #[ORM\Column]
    private array $snapshot;
    #[ORM\Column(name: 'submitted_at')]
    private \DateTimeImmutable $submittedAt;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default'=>1])]
    private int $version = 1;
    // All instants stored in UTC; end is exclusive. Durations must come from the server calculator.
    public function __construct(string $reference, User $requester, AbsenceRequestType $type, string $reason, ?string $comment, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, \DateTimeImmutable $resumeAt, ?int $workingDays, ?int $durationMinutes) {
        $department = $requester->getDepartment() ?? throw new \InvalidArgumentException('Department required');
        if (!preg_match('/^DP-[0-9]{4}-[0-9]{6}$/D', $reference) || trim($reason)==='' || mb_strlen($reason)>2000 || mb_strlen($comment??'')>2000 || $endsAt <= $startsAt || $resumeAt < $endsAt) throw new \InvalidArgumentException('Invalid absence');
        if ($type===AbsenceRequestType::DAYS ? ($workingDays===null || $workingDays<1 || $durationMinutes!==null) : ($workingDays!==null || $durationMinutes===null || $durationMinutes<1 || $durationMinutes>=1440 || $endsAt->getTimestamp()-$startsAt->getTimestamp()!==$durationMinutes*60)) throw new \InvalidArgumentException('Invalid duration');
        $utc=new \DateTimeZone('UTC');
        $this->reference=$reference; $this->requester=$requester; $this->department=$department; $this->type=$type; $this->reason=trim($reason); $this->comment=$comment;
        $this->startsAt=$startsAt->setTimezone($utc); $this->endsAt=$endsAt->setTimezone($utc); $this->resumeAt=$resumeAt->setTimezone($utc);
        $this->workingDays=$workingDays; $this->durationMinutes=$durationMinutes;
        $this->snapshot=['requester'=>trim($requester->getFirstName().' '.$requester->getLastName()),'department'=>$department->getName()];
        $this->submittedAt=new \DateTimeImmutable('now',$utc);
    }
    public function getId(): ?int { return $this->id; }
    public function getReference(): string { return $this->reference; }
    public function getRequester(): User { return $this->requester; }
    public function getDepartment(): Department { return $this->department; }
    public function getType(): AbsenceRequestType { return $this->type; }
    public function getReason(): string { return $this->reason; }
    public function getComment(): ?string { return $this->comment; }
    public function getStartsAt(): \DateTimeImmutable { return $this->startsAt; }
    public function getEndsAt(): \DateTimeImmutable { return $this->endsAt; }
    public function getResumeAt(): \DateTimeImmutable { return $this->resumeAt; }
    public function getWorkingDays(): ?int { return $this->workingDays; }
    public function getDurationMinutes(): ?int { return $this->durationMinutes; }
    public function getStatus(): AbsenceRequestStatus { return $this->status; }
    public function getValidationStep(): int { return $this->validationStep; }
    public function getSnapshot(): array { return $this->snapshot; }
    public function getSubmittedAt(): \DateTimeImmutable { return $this->submittedAt; }
    public function getProcessedAt(): ?\DateTimeImmutable { return $this->processedAt; }
    public function getVersion(): int { return $this->version; }
}
