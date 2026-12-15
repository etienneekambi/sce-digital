<?php
declare(strict_types=1);
namespace App\Tests\Needs;
use App\Entity\{User,Department,Project};
use App\Kernel;
use App\Needs\NeedWriteService;
use App\Security\Permission\PermissionAdministrationError;
use App\Tests\Security\RecipeDatabaseGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;
final class NeedWriteIntegrationTest extends TestCase {
 public function testDraftLifecycle(): void {
  self::assertSame('sce_digital_recette_c7_test',RecipeDatabaseGuard::expectedDatabase());
  (new Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
  $kernel=new Kernel('test',true);$kernel->boot();
  try {
   $c=$kernel->getContainer()->get('test.service_container');$em=$c->get('doctrine')->getManager();$db=$em->getConnection();
   self::assertSame('sce_digital_recette_c7_test',$db->fetchOne('SELECT DATABASE()'));
   $db->beginTransaction();
   try {
    $d=(new Department())->setCode('WRITE_TEST')->setName('Test');
    $u=(new User())->setEmail('write-test@example.invalid')->setPassword('unused')->setFirstName('Test')->setLastName('Needs')->setJobTitle('Test')->setPhonePrimary('000000000')->setRoles(['ROLE_EMPLOYEE'])->setDepartment($d)->setMustChangePassword(false);
    $p=(new Project())->setCode('WRITE_TEST')->setName('Test')->setManager($u);
    foreach([$d,$u,$p] as $entity)$em->persist($entity);$em->flush();
    $s=$c->get(NeedWriteService::class);$actor=$u->getId();
    $data=['projectId'=>$p->getId(),'beneficiary'=>'Test','items'=>[(object)['designation'=>'Cable','quantity'=>'2.375','unit'=>'m','unitPrice'=>'3500']]];
    $r=$s->create($actor,$data);$id=$r['id'];self::assertSame(1,$r['version']);
    self::assertSame('8313.00',$db->fetchOne('SELECT known_total FROM need_request WHERE id=?',[$id]));
    $r=$s->update($actor,$id,$data+['version'=>1]);self::assertSame(2,$r['version']);
    try{$s->update($actor,$id,$data+['version'=>1]);self::fail('Stale version accepted');}catch(PermissionAdministrationError $e){self::assertSame(409,$e->status);}
    $r=$s->submit($actor,$id,2);self::assertSame('submitted',$r['status']);self::assertMatchesRegularExpression('/^DB-[0-9]{4}-[0-9]{6}$/',$r['reference']);
    self::assertNotEmpty($db->fetchOne('SELECT snapshot FROM need_request WHERE id=?',[$id]));
    try{$s->delete($actor,$id,3);self::fail('Submitted request deleted');}catch(PermissionAdministrationError $e){self::assertSame(409,$e->status);}
    $draft=$s->create($actor,$data);$s->delete($actor,$draft['id'],1);self::assertFalse($db->fetchOne('SELECT id FROM need_request WHERE id=?',[$draft['id']]));
   }finally{$db->rollBack();}
  }finally{$kernel->shutdown();}
 }
}
