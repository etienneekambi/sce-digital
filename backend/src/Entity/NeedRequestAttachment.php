<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
use App\Enum\NeedRequestStatus;
use App\Repository\NeedRequestAttachmentRepository;
#[\Symfony\Component\DependencyInjection\Attribute\Exclude]
#[ORM\Entity(repositoryClass: NeedRequestAttachmentRepository::class)]
#[ORM\Table(name: 'need_request_attachment')]
class NeedRequestAttachment {
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: NeedRequest::class)]
    #[ORM\JoinColumn(name: "request_id", nullable: false, onDelete: "RESTRICT")]
    private NeedRequest $request;

    #[ORM\ManyToOne(targetEntity: NeedRequestItem::class)]
    #[ORM\JoinColumn(name: "item_id", nullable: true, onDelete: "RESTRICT")]
    private ?NeedRequestItem $item = null;

    #[ORM\Column(length: 255)]
    private string $originalName;

    #[ORM\Column(length: 64, unique: true)]
    private string $storageKey;

    #[ORM\Column(length: 120)]
    private string $mimeType;

    #[ORM\Column]
    private int $sizeBytes;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: "uploaded_by_id", nullable: false, onDelete: "RESTRICT")]
    private User $uploadedBy;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(NeedRequest $request, ?NeedRequestItem $item, string $originalName, string $storageKey, string $mimeType, int $sizeBytes, User $uploadedBy) {
        $request->assertDraft();
        if ($item !== null && $item->getRequest() !== $request) throw new \InvalidArgumentException('Item belongs to another request');
        if (!preg_match('/^[a-f0-9]{64}$/D',$storageKey) || $sizeBytes<1 || $originalName==='' || mb_strlen($originalName)>255 || $mimeType==='' || strlen($mimeType)>120) throw new \InvalidArgumentException('Invalid attachment metadata');
        $this->request=$request; $this->item=$item; $this->originalName=$originalName; $this->storageKey=$storageKey; $this->mimeType=$mimeType; $this->sizeBytes=$sizeBytes; $this->uploadedBy=$uploadedBy;
        $this->createdAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }

    public function getId(): ?int { return $this->id; }
    public function getRequest(): NeedRequest { return $this->request; }
    public function getItem(): ?NeedRequestItem { return $this->item; }
    public function getOriginalName(): string { return $this->originalName; }
    public function getStorageKey(): string { return $this->storageKey; }
    public function getMimeType(): string { return $this->mimeType; }
    public function getSizeBytes(): int { return $this->sizeBytes; }
    public function getUploadedBy(): User { return $this->uploadedBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
