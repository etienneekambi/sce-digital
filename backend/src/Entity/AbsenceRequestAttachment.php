<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[\Symfony\Component\DependencyInjection\Attribute\Exclude]
#[ORM\Entity]
#[ORM\Table(name: 'absence_request_attachment')]
class AbsenceRequestAttachment {
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id=null;
    #[ORM\OneToOne(targetEntity: AbsenceRequest::class)]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'RESTRICT')] private AbsenceRequest $request;
    #[ORM\Column(length: 255)] private string $originalName;
    #[ORM\Column(length: 64, unique: true)] private string $storageKey;
    #[ORM\Column(length: 100)] private string $mimeType;
    #[ORM\Column] private int $sizeBytes;
    public function __construct(AbsenceRequest $request, string $originalName, string $storageKey, string $mimeType, int $sizeBytes) {
        if (trim($originalName)==='' || mb_strlen($originalName)>255 || !preg_match('/^[a-f0-9]{64}$/D',$storageKey) || !in_array($mimeType,['application/pdf','image/jpeg','image/png'],true) || $sizeBytes<1 || $sizeBytes>10485760) throw new \InvalidArgumentException('Invalid attachment metadata');
        $this->request=$request; $this->originalName=$originalName; $this->storageKey=$storageKey; $this->mimeType=$mimeType; $this->sizeBytes=$sizeBytes;
    }
}
