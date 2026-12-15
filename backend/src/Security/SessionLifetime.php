<?php
declare(strict_types=1);
namespace App\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
final class SessionLifetime
{
    public function __construct(#[Autowire('%sce.session_absolute_seconds%')] private readonly int $absoluteSeconds) {}
    public function remaining(mixed $start,mixed $last,int $idleMinutes,int $now): int
    {
        if (!is_int($start)||!is_int($last)||$start<1||$last<$start||$last>$now||$this->absoluteSeconds<1) return 0;
        return max(0,min($start+$this->absoluteSeconds,$last+max(5,min(120,$idleMinutes))*60)-$now);
    }
}
