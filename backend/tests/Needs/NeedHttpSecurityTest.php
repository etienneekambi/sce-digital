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
final class NeedHttpSecurityTest extends WebTestCase {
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
 public function testAnonymous(): void{$this->call('GET','/api/needs',401);}
 public function testMissingCsrf(): void{$this->login('a');$this->call('POST','/api/needs',403,$this->payload());}
 public function testDirectorsCannotCreate(): void{foreach(['dg','do'] as $key){$csrf=$this->login($key);$this->call('POST','/api/needs',403,$this->payload(),$csrf);}}
 public function testPrivateDraftAndForeignWrites(): void{$id=$this->draft($this->login('a'));foreach(['b','dg','do','assistant','head'] as $key){$csrf=$this->login($key);$this->call('GET','/api/needs/'.$id,404);self::assertSame([], $this->call('GET','/api/needs',200)['items']);if($key==='b'){$this->call('PUT','/api/needs/'.$id,404,$this->payload()+['version'=>1],$csrf);$this->call('DELETE','/api/needs/'.$id,404,['version'=>1],$csrf);}}}
 public function testSubmissionAndImmutability(): void{$csrf=$this->login('a');$id=$this->draft($csrf);$r=$this->call('POST','/api/needs/'.$id.'/submit',200,['version'=>1],$csrf);self::assertSame('submitted',$r['status']);$this->call('PUT','/api/needs/'.$id,409,$this->payload()+['version'=>2],$csrf);$this->call('DELETE','/api/needs/'.$id,409,['version'=>2],$csrf);$this->call('POST','/api/needs/'.$id.'/submit',409,['version'=>1],$csrf);foreach(['dg','do','assistant','head'] as $key){$this->login($key);$this->call('GET','/api/needs/'.$id,200);}$this->login('b');$this->call('GET','/api/needs/'.$id,404);}
 public function testForgedAmount(): void{$csrf=$this->login('a');$p=$this->payload();$p['items'][0]['totalAmount']='1';$this->call('POST','/api/needs',422,$p,$csrf);self::assertSame(0,(int)$this->db->fetchOne('SELECT COUNT(*) FROM need_request'));$id=$this->draft($csrf);self::assertSame('8313.00',$this->db->fetchOne('SELECT known_total FROM need_request WHERE id=?',[$id]));}
 public function testRevocation(): void{$csrf=$this->login('a');$id=$this->draft($csrf);$this->db->insert('user_permission',['user_id'=>$this->users['a']->getId(),'permission_id'=>$this->db->fetchOne("SELECT id FROM permission WHERE code='request.create'"),'effect'=>'DENY']);$this->call('PUT','/api/needs/'.$id,403,$this->payload()+['version'=>1],$csrf);}
 public function testStaleVersionAndInactiveProject(): void{$csrf=$this->login('a');$id=$this->draft($csrf);$this->call('PUT','/api/needs/'.$id,200,$this->payload()+['version'=>1],$csrf);$this->call('PUT','/api/needs/'.$id,409,$this->payload()+['version'=>1],$csrf);$this->db->update('project',['is_active'=>0],['id'=>$this->project]);$this->call('POST','/api/needs/'.$id.'/submit',422,['version'=>2],$csrf);self::assertSame('draft',$this->db->fetchOne('SELECT status FROM need_request WHERE id=?',[$id]));}
}
