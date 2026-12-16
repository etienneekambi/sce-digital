<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[\Symfony\Component\DependencyInjection\Attribute\Exclude]
#[ORM\Entity]
#[ORM\Table(name: 'absence_request_decision')]
class AbsenceRequestDecision {
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity: AbsenceRequest::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private AbsenceRequest $request;
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private User $actor;
    #[ORM\Column] private int $step;
    #[ORM\Column(length: 32)] private string $decision;
    #[ORM\Column(type: 'text', nullable: true)] private ?string $comment;
    #[ORM\Column] private \DateTimeImmutable $createdAt;
    #[ORM\Column(type: 'json', nullable: true)] private ?array $metadata = null;
    #[ORM\Column(length: 64, nullable: true)] private ?string $attachmentKey = null;
    #[ORM\Column(length: 255, nullable: true)] private ?string $attachmentName = null;
    #[ORM\Column(length: 100, nullable: true)] private ?string $attachmentMime = null;
    #[ORM\Column(nullable: true)] private ?int $attachmentSize = null;
    public function __construct(AbsenceRequest $request, User $actor, int $step, string $decision, ?string $comment) {
        if ($step<1 || $step>3 || !in_array($decision,['approved','rejected','complement_required','unfavorable','complement_submitted','closed_for_resubmit','department_bypassed','override_approve','override_reject'],true) || mb_strlen($comment??'')>2000) throw new \InvalidArgumentException('Invalid decision');
        $this->request=$request; $this->actor=$actor; $this->step=$step; $this->decision=$decision; $this->comment=$comment; $this->createdAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
}
