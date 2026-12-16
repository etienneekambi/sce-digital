<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[\Symfony\Component\DependencyInjection\Attribute\Exclude]
#[ORM\Entity]
#[ORM\Table(name: 'absence_holiday')]
class AbsenceHoliday {
    #[ORM\Id, ORM\Column(type: 'date_immutable')] private \DateTimeImmutable $day;
    #[ORM\Column(length: 180)] private string $label;
    public function __construct(\DateTimeImmutable $day, string $label) { if (trim($label)==='' || mb_strlen($label)>180) throw new \InvalidArgumentException('Invalid label'); $this->day=$day->setTime(0,0); $this->label=trim($label); }
    public function getDay(): \DateTimeImmutable { return $this->day; }
    public function getLabel(): string { return $this->label; }
}
