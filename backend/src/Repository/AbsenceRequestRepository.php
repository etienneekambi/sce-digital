<?php
declare(strict_types=1);
namespace App\Repository;
use App\Entity\AbsenceRequest;
use App\Entity\User;
use App\Enum\AbsenceRequestStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
final class AbsenceRequestRepository extends ServiceEntityRepository {
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, AbsenceRequest::class); }
    // Caller must hold a pessimistic write lock on the requester in the same transaction.
    public function hasOverlap(User $requester, \DateTimeImmutable $start, \DateTimeImmutable $end): bool {
        $utc=new \DateTimeZone('UTC');
        return (int)$this->createQueryBuilder('a')->select('COUNT(a.id)')->where('a.requester = :owner')->andWhere('a.startsAt < :end AND a.endsAt > :start')->andWhere('a.status IN (:statuses)')->setParameter('owner',$requester)->setParameter('start',$start->setTimezone($utc))->setParameter('end',$end->setTimezone($utc))->setParameter('statuses',array_map(static fn($s)=>$s->value,[AbsenceRequestStatus::SUBMITTED,AbsenceRequestStatus::IN_REVIEW,AbsenceRequestStatus::COMPLEMENT_REQUIRED,AbsenceRequestStatus::APPROVED]))->getQuery()->getSingleScalarResult()>0;
    }
}
