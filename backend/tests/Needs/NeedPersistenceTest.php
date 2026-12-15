<?php
declare(strict_types=1);
namespace App\Tests\Needs;
use App\Entity\{User,Department,Project,NeedRequest,NeedRequestItem,NeedRequestAttachment};
use App\Kernel;
use App\Needs\NeedReferenceAllocator;
use App\Tests\Security\RecipeDatabaseGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;
final class NeedPersistenceTest extends TestCase {
 public function testPersistenceAndSequenceRollback(): void {
  self::assertSame('sce_digital_recette_c7_test',RecipeDatabaseGuard::expectedDatabase());
  (new Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
  $kernel=new Kernel('test',true); $kernel->boot();
  try {
   $em=$kernel->getContainer()->get('test.service_container')->get('doctrine')->getManager(); $db=$em->getConnection();
   self::assertSame('sce_digital_recette_c7_test',$db->fetchOne('SELECT DATABASE()'));
   foreach(['need_request','need_request_item','need_request_attachment','need_request_sequence'] as $table) self::assertSame(0,(int)$db->fetchOne('SELECT COUNT(*) FROM '.$table));
   $db->beginTransaction();
   try {
    $u=(new User())->setEmail('needs-test@example.invalid')->setPassword('unused')->setFirstName('Test')->setLastName('Needs')->setJobTitle('Test')->setPhonePrimary('000000000')->setRoles(['ROLE_EMPLOYEE']);
    $d=(new Department())->setCode('TESTNEED')->setName('Test'); $p=(new Project())->setCode('TESTNEED')->setName('Test')->setManager($u);
    foreach([$u,$d,$p] as $entity) $em->persist($entity); $em->flush();
    $r=new NeedRequest($u,$d,$p,'Test Needs',$u); $i=new NeedRequestItem($r,'Papier','5','ramette','3500',1); $a=new NeedRequestAttachment($r,$i,'test.pdf',str_repeat('a',64),'application/pdf',123,$u);
    foreach([$r,$i,$a] as $entity) $em->persist($entity); $em->flush();
    self::assertNull($r->getReference()); self::assertSame('17500.00',$i->getTotalAmount());
    $allocator=new NeedReferenceAllocator($db); $now=new \DateTimeImmutable('2026-12-15T12:00:00Z');
    $ref=$allocator->allocate($now); self::assertSame('DB-2026-000001',$ref); self::assertSame('DB-2026-000002',$allocator->allocate($now));
    $r->recordSubmission($ref,['project'=>'Test'],'17500.00',true,$now); $em->flush(); $id=$r->getId(); $em->clear();
    $saved=$em->find(NeedRequest::class,$id); self::assertSame($ref,$saved->getReference()); self::assertSame('submitted',$saved->getStatus()->value);
    $this->expectException(\LogicException::class); $saved->assertDraft();
   } finally { $db->rollBack(); }
  } finally { $kernel->shutdown(); }
 }
}
