<?php
declare(strict_types=1);
namespace App\Tests\Needs;
use App\Entity\{User,Department,Project};
use App\Kernel;
use App\Tests\Security\RecipeDatabaseGuard;
use Doctrine\DBAL\{Connection,DriverManager};
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Dotenv\Dotenv;
final class NeedConcurrencyTest extends WebTestCase {
 private ?Connection $db=null;
 private KernelBrowser $browser;
 private string $password;
 private int $department,$project;
 private array $users=[];
 private const BASE=['app_user'=>0,'department'=>0,'project'=>0,'need_request'=>0,'need_request_item'=>0,'need_request_attachment'=>0,'need_request_sequence'=>0,'permission'=>19,'role_permission'=>48,'user_permission'=>0,'permission_audit_log'=>0];
 protected static function getKernelClass(): string{return Kernel::class;}
 protected function setUp(): void {
  parent::setUp(); self::assertSame('sce_digital_recette_c7_test',RecipeDatabaseGuard::expectedDatabase());
  (new Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
  $this->browser=static::createClient(['environment'=>'test','debug'=>true]);
  $em=static::getContainer()->get('doctrine')->getManager();$original=$em->getConnection();
  self::assertSame('sce_digital_recette_c7_test',$original->fetchOne('SELECT DATABASE()'));
  $db=DriverManager::getConnection($original->getParams());self::assertSame('sce_digital_recette_c7_test',$db->fetchOne('SELECT DATABASE()'));
  foreach(self::BASE as $t=>$n)self::assertSame($n,(int)$db->fetchOne('SELECT COUNT(*) FROM '.$t),$t);
  $this->db=$db;$this->password=bin2hex(random_bytes(16));
  $d=(new Department())->setCode('C5HTTP')->setName('Recette');$em->persist($d);
  foreach(['a'=>'ROLE_EMPLOYEE','b'=>'ROLE_EMPLOYEE','dg'=>'ROLE_DG','do'=>'ROLE_DO','assistant'=>'ROLE_ASSISTANT','head'=>'ROLE_DEPARTMENT_HEAD'] as $key=>$role){
   $u=(new User())->setEmail('c5-'.$key.'@example.invalid')->setPassword(password_hash($this->password,PASSWORD_BCRYPT,['cost'=>4]))->setFirstName('Recette')->setLastName($key)->setJobTitle('Test')->setPhonePrimary('000000000')->setRoles([$role])->setDepartment($d)->setMustChangePassword(false);$em->persist($u);$this->users[$key]=$u;
  }
  $p=(new Project())->setCode('C5HTTP')->setName('Recette')->setManager($this->users['a']);$em->persist($p);$em->flush();$this->department=$d->getId();$this->project=$p->getId();
 }
 protected function tearDown(): void {
  try{if($this->db){$this->db->transactional(function(Connection $db){foreach(['need_request_attachment','need_request_item','need_request','need_request_sequence','permission_audit_log','user_permission','project','app_user','department'] as $t)$db->executeStatement('DELETE FROM '.$t);});foreach(self::BASE as $t=>$n)self::assertSame($n,(int)$this->db->fetchOne('SELECT COUNT(*) FROM '.$t),$t);}}finally{$this->db?->close();parent::tearDown();}
 }
 private function call(string $method,string $path,int $status,?array $body=null,?string $csrf=null): array {
  $headers=['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>'application/json'];if($csrf!==null)$headers['HTTP_X_CSRF_TOKEN']=$csrf;
  $this->browser->request($method,$path,[],[],$headers,$body===null?null:json_encode($body,JSON_THROW_ON_ERROR));$r=$this->browser->getResponse();self::assertSame($status,$r->getStatusCode(),$method.' '.$path.' '.$r->getContent());if($status===204)return [];return json_decode((string)$r->getContent(),true,512,JSON_THROW_ON_ERROR);
 }
 private function login(string $key): string {
  $this->browser->restart();$csrf=$this->call('GET','/api/auth/csrf',200)['token'];$this->call('POST','/api/auth/login',200,['email'=>$this->users[$key]->getEmail(),'password'=>$this->password],$csrf);return $this->call('GET','/api/auth/csrf',200)['token'];
 }
 private function payload(): array{return ['projectId'=>$this->project,'beneficiary'=>'Recette','items'=>[['designation'=>'Cable','quantity'=>'2.375','unit'=>'m','unitPrice'=>'3500']]];}
 private function draft(string $csrf): int{return $this->call('POST','/api/needs',201,$this->payload(),$csrf)['id'];}
 private function race(int $a,int $b): array {
  $dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'sce-c5-'.bin2hex(random_bytes(12));
  if(!mkdir($dir)) throw new \RuntimeException('Cannot create barrier directory');
  $gate=$dir.DIRECTORY_SEPARATOR.'go';$jobs=[];
  try {
   foreach([$a,$b] as $i=>$id){
    $ready=$dir.DIRECTORY_SEPARATOR.'ready'.$i;
    $proc=proc_open([PHP_BINARY,__DIR__.'/NeedConcurrentWorker.php',(string)$this->users['a']->getId(),(string)$id,$gate,$ready],[0=>['pipe','r'],1=>['file',$dir.'/out'.$i,'w'],2=>['file',$dir.'/err'.$i,'w']],$pipes,dirname(__DIR__,2));
    if(!is_resource($proc)) throw new \RuntimeException('Worker launch failed');
    fclose($pipes[0]);$jobs[]=$proc;
   }
   $deadline=microtime(true)+30;
   while(!is_file($dir.'/ready0')||!is_file($dir.'/ready1')){if(microtime(true)>$deadline)throw new \RuntimeException('Workers not ready: '.@file_get_contents($dir.'/err0').' '.@file_get_contents($dir.'/err1'));usleep(10000);}
   self::assertNotSame(file_get_contents($dir.'/ready0'),file_get_contents($dir.'/ready1'));
   touch($gate);$deadline=microtime(true)+40;$results=[];
   foreach($jobs as $i=>$proc){
    do {$status=proc_get_status($proc);if(!$status['running'])break;if(microtime(true)>$deadline)throw new \RuntimeException('Worker timeout');usleep(10000);}while(true);
    $exit=$status['exitcode'];proc_close($proc);unset($jobs[$i]);
    self::assertSame(0,$exit,(string)file_get_contents($dir.'/err'.$i));
    $results[]=json_decode(file_get_contents($dir.'/out'.$i),true,512,JSON_THROW_ON_ERROR);
   }
   return $results;
  } finally {foreach($jobs as $proc){proc_terminate($proc);proc_close($proc);}foreach(glob($dir.'/*')?:[] as $file)unlink($file);rmdir($dir);}
 }
 public function testConcurrentSameDraft(): void {
  $id=$this->draft($this->login('a'));$r=$this->race($id,$id);$codes=array_column($r,'status');sort($codes);self::assertSame([200,409],$codes);
  self::assertSame('submitted',$this->db->fetchOne('SELECT status FROM need_request WHERE id=?',[$id]));
  self::assertSame(1,(int)$this->db->fetchOne('SELECT SUM(last_number) FROM need_request_sequence'));
  self::assertSame(1,(int)$this->db->fetchOne("SELECT COUNT(*) FROM permission_audit_log WHERE action='NEED_SUBMIT'"));
 }
 public function testConcurrentDistinctDrafts(): void {
  $csrf=$this->login('a');$a=$this->draft($csrf);$b=$this->draft($csrf);$r=$this->race($a,$b);self::assertSame([200,200],array_column($r,'status'));
  $refs=array_column(array_column($r,'result'),'reference');self::assertCount(2,array_unique($refs));
  self::assertSame(2,(int)$this->db->fetchOne('SELECT SUM(last_number) FROM need_request_sequence'));
  self::assertSame(2,(int)$this->db->fetchOne("SELECT COUNT(*) FROM need_request WHERE status='submitted'"));
 }
 public function testSnapshotAndPartialAmount(): void {
  $csrf=$this->login('a');$p=$this->payload();$p['items'][]=['designation'=>'Unknown','quantity'=>'1','unit'=>'u','unitPrice'=>null];$id=$this->call('POST','/api/needs',201,$p,$csrf)['id'];
  $this->call('POST','/api/needs/'.$id.'/submit',200,['version'=>1],$csrf);
  $row=$this->db->fetchAssociative('SELECT snapshot,known_total,amount_complete FROM need_request WHERE id=?',[$id]);self::assertSame('8313.00',$row['known_total']);self::assertSame(0,(int)$row['amount_complete']);
  $snapshot=json_decode($row['snapshot'],true,512,JSON_THROW_ON_ERROR);self::assertSame('Recette',$snapshot['project']['name']);self::assertSame('Recette',$snapshot['department']['name']);
  $this->db->update('project',['name'=>'Changed'],['id'=>$this->project]);$this->db->update('department',['name'=>'Changed'],['id'=>$this->department]);
  self::assertSame($row['snapshot'],$this->db->fetchOne('SELECT snapshot FROM need_request WHERE id=?',[$id]));
 }
 public function testAnnualSequenceAndRollback(): void {
  $db=$this->db;$allocator=new \App\Needs\NeedReferenceAllocator($db);$db->beginTransaction();
  try {self::assertSame('DB-2026-000001',$allocator->allocate(new \DateTimeImmutable('2026-12-31T22:59:59Z')));self::assertSame('DB-2027-000001',$allocator->allocate(new \DateTimeImmutable('2026-12-31T23:00:00Z')));}finally{$db->rollBack();}
  self::assertSame(0,(int)$db->fetchOne('SELECT COUNT(*) FROM need_request_sequence'));
  $csrf=$this->login('a');$id=$this->draft($csrf);$year=(int)(new \DateTimeImmutable('now',new \DateTimeZone('Africa/Douala')))->format('Y');
  $db->insert('need_request_sequence',['year'=>$year,'last_number'=>999999]);$before=$db->fetchAssociative('SELECT * FROM need_request WHERE id=?',[$id]);$items=$db->fetchAllAssociative('SELECT * FROM need_request_item WHERE request_id=?',[$id]);$audit=(int)$db->fetchOne('SELECT COUNT(*) FROM permission_audit_log');
  $this->call('POST','/api/needs/'.$id.'/submit',409,['version'=>1],$csrf);
  self::assertSame($before,$db->fetchAssociative('SELECT * FROM need_request WHERE id=?',[$id]));self::assertSame($items,$db->fetchAllAssociative('SELECT * FROM need_request_item WHERE request_id=?',[$id]));self::assertSame($audit,(int)$db->fetchOne('SELECT COUNT(*) FROM permission_audit_log'));self::assertSame(999999,(int)$db->fetchOne('SELECT last_number FROM need_request_sequence WHERE year=?',[$year]));
 }
}
