<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
use App\Enum\NeedRequestStatus;
use App\Repository\NeedRequestItemRepository;
#[\Symfony\Component\DependencyInjection\Attribute\Exclude]
#[ORM\Entity(repositoryClass: NeedRequestItemRepository::class)]
#[ORM\Table(name: 'need_request_item')]
class NeedRequestItem {
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: NeedRequest::class)]
    #[ORM\JoinColumn(name: "request_id", nullable: false, onDelete: "RESTRICT")]
    private NeedRequest $request;

    #[ORM\Column(length: 500)]
    private string $designation;

    #[ORM\Column(type: "decimal", precision: 10, scale: 3)]
    private string $quantity;

    #[ORM\Column(length: 40)]
    private string $unit;

    #[ORM\Column(type: "decimal", precision: 12, scale: 2, nullable: true)]
    private ?string $unitPrice = null;

    #[ORM\Column(type: "decimal", precision: 18, scale: 2, nullable: true)]
    private ?string $totalAmount = null;

    #[ORM\Column]
    private int $position;

    public function __construct(NeedRequest $request, string $designation, string $quantity, string $unit, ?string $unitPrice, int $position) {
        $request->assertDraft(); $this->request=$request; $this->designation=trim($designation); $this->unit=trim($unit); $this->position=$position;
        if ($this->designation==='' || mb_strlen($this->designation)>500 || $this->unit==='' || mb_strlen($this->unit)>40 || $position<1) throw new \InvalidArgumentException('Invalid item');
        $this->quantity=\App\Needs\NeedAmounts::quantity($quantity); $this->unitPrice=$unitPrice===null?null:\App\Needs\NeedAmounts::price($unitPrice);
        $this->totalAmount=\App\Needs\NeedAmounts::line($this->quantity,$this->unitPrice);
    }

    public function getId(): ?int { return $this->id; }
    public function getRequest(): NeedRequest { return $this->request; }
    public function getDesignation(): string { return $this->designation; }
    public function getQuantity(): string { return $this->quantity; }
    public function getUnit(): string { return $this->unit; }
    public function getUnitPrice(): ?string { return $this->unitPrice; }
    public function getTotalAmount(): ?string { return $this->totalAmount; }
    public function getPosition(): int { return $this->position; }
}
