<?php
declare(strict_types=1);
namespace App\Repository;
use App\Entity\NeedRequest;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
final class NeedRequestRepository extends ServiceEntityRepository {
 public function __construct(ManagerRegistry $registry) { parent::__construct($registry, NeedRequest::class); }
}
