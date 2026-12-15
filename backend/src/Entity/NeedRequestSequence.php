<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
use App\Enum\NeedRequestStatus;
use App\Repository\NeedRequestSequenceRepository;
#[\Symfony\Component\DependencyInjection\Attribute\Exclude]
#[ORM\Entity(repositoryClass: NeedRequestSequenceRepository::class)]
#[ORM\Table(name: 'need_request_sequence')]
class NeedRequestSequence {
    #[ORM\Id]
    #[ORM\Column]
    private int $year;

    #[ORM\Column]
    private int $lastNumber = 0;

    public function __construct(int $year) { if ($year<2000 || $year>9999) throw new \InvalidArgumentException('Invalid year'); $this->year=$year; }

    public function getYear(): int { return $this->year; }
    public function getLastNumber(): int { return $this->lastNumber; }
}
