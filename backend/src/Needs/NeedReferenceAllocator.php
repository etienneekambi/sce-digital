<?php
declare(strict_types=1);
namespace App\Needs;
use Doctrine\DBAL\Connection;
final class NeedReferenceAllocator {
    public function __construct(private Connection $db) {}
    /** Must be called inside the same transaction as the submission. */
    public function allocate(\DateTimeImmutable $now): string {
        if (!$this->db->isTransactionActive()) throw new \LogicException('Submission transaction required');
        $year=(int)$now->setTimezone(new \DateTimeZone('Africa/Douala'))->format('Y');
        $this->db->executeStatement('INSERT INTO need_request_sequence (year,last_number) VALUES (?,0) ON DUPLICATE KEY UPDATE year=year',[$year]);
        $last=(int)$this->db->fetchOne('SELECT last_number FROM need_request_sequence WHERE year=? FOR UPDATE',[$year]);
        if ($last>=999999) throw new \OverflowException('Annual sequence exhausted');
        $next=$last+1; $this->db->executeStatement('UPDATE need_request_sequence SET last_number=? WHERE year=?',[$next,$year]);
        return sprintf('DB-%04d-%06d',$year,$next);
    }
}
