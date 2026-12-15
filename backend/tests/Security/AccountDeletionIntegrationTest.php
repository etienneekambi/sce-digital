<?php
declare(strict_types=1);
namespace App\Tests\Security;

use App\Entity\User;
use App\Kernel;
use App\Security\Permission\AccountMutationService;
use App\Security\Permission\PermissionAdministrationError;
use App\Security\Permission\PermissionUnavailable;
use App\Security\Permission\PermissionResolver;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Dotenv\Dotenv;

final class AccountDeletionIntegrationTest extends \Symfony\Bundle\FrameworkBundle\Test\WebTestCase
{
    private ?Connection $db = null;
    private \Symfony\Bundle\FrameworkBundle\KernelBrowser $browser;
    private AccountMutationService $service;
    private array $ids = [];
    private string $password;
    protected static function getKernelClass(): string { return Kernel::class; }
    protected function setUp(): void
    {
        parent::setUp();
        $this->password = bin2hex(random_bytes(16));
        self::assertSame('sce_digital_recette_c7_test', RecipeDatabaseGuard::expectedDatabase());
        (new Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
        $this->browser = self::createClient(['environment'=>'test']);
        $original = self::getContainer()->get('doctrine')->getConnection();
        self::assertSame('sce_digital_recette_c7_test', $original->fetchOne('SELECT DATABASE()'));
        $db = DriverManager::getConnection($original->getParams());
        self::assertSame('sce_digital_recette_c7_test', $db->fetchOne('SELECT DATABASE()'));
        foreach (RecipeBaseline::COUNTS as $table=>$count) {
            self::assertSame($count,(int)$db->fetchOne('SELECT COUNT(*) FROM '.$table),$table);
        }
        $this->db = $db;
        $this->service = self::getContainer()->get(AccountMutationService::class);
    }
    protected function tearDown(): void
    {
        try {
            if ($this->db !== null) {
                $this->db->transactional(function (): void {
                    foreach ($this->ids as $id) {
                        $this->db->delete('permission_audit_log',['actor_id'=>$id]);
                        $this->db->delete('user_permission',['user_id'=>$id]);
                    }
                    foreach ($this->ids as $id) $this->db->delete('app_user',['id'=>$id]);
                });
                foreach (RecipeBaseline::COUNTS as $table=>$count) {
                    self::assertSame($count,(int)$this->db->fetchOne('SELECT COUNT(*) FROM '.$table),$table);
                }
            }
        } finally { $this->db?->close(); parent::tearDown(); }
    }
    private function user(string $role='ROLE_EMPLOYEE', bool $active=true): int
    {
        $em=self::getContainer()->get('doctrine')->getManager();
        $u=(new User())->setEmail('ams-'.bin2hex(random_bytes(8)).'@example.invalid')
            ->setPassword(password_hash($this->password,PASSWORD_BCRYPT,['cost'=>4]))
            ->setFirstName('Test')->setLastName('AMS')->setJobTitle('Test')->setPhonePrimary('000000000')
            ->setRoles([$role])->setActive($active)->setMustChangePassword(false);
        $em->persist($u); $em->flush();
        $this->ids[]=$u->getId(); return $u->getId();
    }
    private function grant(int $id,string $code,string $effect='ALLOW'): void
    {
        $p=$this->db->fetchOne('SELECT id FROM permission WHERE code=?',[$code]);
        self::assertNotFalse($p);
        $this->db->insert('user_permission',['user_id'=>$id,'permission_id'=>$p,'effect'=>$effect]);
    }
    private function operator(): int { $id=$this->user(); $this->grant($id,'user.manage'); return $id; }
    private function row(int $id): array { return $this->db->fetchAssociative('SELECT * FROM app_user WHERE id=?',[$id]); }
    private function audits(): int { return (int)$this->db->fetchOne('SELECT COUNT(*) FROM permission_audit_log'); }
    private function reject(int $status, callable $call): void
    {
        $before=$this->db->fetchAllAssociative('SELECT * FROM app_user ORDER BY id'); $n=$this->audits();
        try { $call(); self::fail('Expected rejection'); }
        catch (PermissionAdministrationError $e) { self::assertSame($status,$e->status); }
        self::assertSame($before,$this->db->fetchAllAssociative('SELECT * FROM app_user ORDER BY id'));
        self::assertSame($n,$this->audits());
    }
    public function testDEL01Ordinary(): void { $this->user('ROLE_ADMIN'); $a=$this->operator(); $u=$this->user(); self::assertTrue($this->service->deleteAccount($a,$u)['changed']); self::assertSame(0,(int)$this->row($u)['is_active']); }
    public function testDEL02Unauthorized(): void { $a=$this->user(); $u=$this->user(); $this->reject(403,fn()=> $this->service->deleteAccount($a,$u)); }
    public function testDEL03MissingActor(): void { $u=$this->user(); $this->reject(403,fn()=> $this->service->deleteAccount(0,$u)); }
    public function testDEL04MissingTarget(): void { $a=$this->user('ROLE_ADMIN'); $this->reject(404,fn()=> $this->service->deleteAccount($a,0)); }
    public function testDEL05Self(): void { $a=$this->user('ROLE_ADMIN'); $this->user('ROLE_ADMIN'); $this->reject(409,fn()=> $this->service->deleteAccount($a,$a)); }
    public function testDEL06LastEffectiveAdmin(): void { $a=$this->user('ROLE_ADMIN'); $this->reject(409,fn()=> $this->service->deleteAccount($a,$a)); }
    public function testDEL07OtherAdmin(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user('ROLE_ADMIN'); self::assertTrue($this->service->deleteAccount($a,$u)['changed']); self::assertSame(1,(int)$this->row($a)['is_active']); }
    private function deleted(): array { $a=$this->user('ROLE_ADMIN'); $u=$this->user(); $this->service->deleteAccount($a,$u); return [$a,$u]; }
    public function testDEL08Repeat(): void { [$a,$u]=$this->deleted(); $before=$this->row($u); self::assertFalse($this->service->deleteAccount($a,$u)['changed']); self::assertSame($before,$this->row($u)); self::assertSame(1,$this->audits()); }
    public function testDEL09Reactivate(): void { [$a,$u]=$this->deleted(); $this->reject(409,fn()=> $this->service->setActive($a,$u,true)); }
    public function testDEL10Roles(): void { [$a,$u]=$this->deleted(); $this->reject(409,fn()=> $this->service->changeRoles($a,$u,['ROLE_DO'])); }
    public function testDEL11Reset(): void { [$a,$u]=$this->deleted(); $this->reject(409,fn()=> $this->service->resetPassword($a,$u)); }
    public function testDEL12Exceptions(): void { [$a,$u]=$this->deleted(); $svc=new \App\Security\Permission\UserPermissionAdministration($this->db); $v=$svc->detail($a,$u)['version']; $this->reject(409,fn()=> $svc->replace($a,$u,[['code'=>'profile.manage','effect'=>'DENY']],$v)); self::assertSame(0,(int)$this->db->fetchOne('SELECT COUNT(*) FROM user_permission')); }
    public function testDEL13Privileged(): void { $this->user('ROLE_ADMIN'); $a=$this->operator(); $u=$this->user('ROLE_DO'); $this->reject(403,fn()=> $this->service->deleteAccount($a,$u)); $v=$this->operator(); $this->reject(403,fn()=> $this->service->deleteAccount($a,$v)); }
    public function testDEL14References(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user(); $this->grant($u,'profile.manage'); $before=$this->row($u); $refs=$this->db->fetchAllAssociative('SELECT * FROM user_permission WHERE user_id=?',[$u]); $this->service->deleteAccount($a,$u); $after=$this->row($u); foreach (['id','email','password','roles'] as $key) self::assertSame($before[$key],$after[$key]); self::assertSame($refs,$this->db->fetchAllAssociative('SELECT * FROM user_permission WHERE user_id=?',[$u])); }
    public function testDEL15Metadata(): void { [$a,$u]=$this->deleted(); $r=$this->row($u); self::assertNotNull($r['deleted_at']); self::assertSame($a,(int)$r['deleted_by']); }
    public function testDEL16Version(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user(); $v=(int)$this->row($u)['security_version']; $this->service->deleteAccount($a,$u); self::assertSame($v+1,(int)$this->row($u)['security_version']); }
    public function testDEL17Audit(): void { [$a,$u]=$this->deleted(); $r=$this->db->fetchAssociative('SELECT * FROM permission_audit_log'); self::assertSame($a,(int)$r['actor_id']); self::assertSame('user:'.$u,$r['target']); self::assertSame('ACCOUNT_DELETE',$r['action']); $before=json_decode($r['before_state'],true,32,JSON_THROW_ON_ERROR); $after=json_decode($r['after_state'],true,32,JSON_THROW_ON_ERROR); self::assertTrue($before['active']); self::assertNull($before['deletedAt']); self::assertFalse($after['active']); self::assertSame($a,$after['deletedBy']); self::assertSame($this->row($u)['deleted_at'],$after['deletedAt']); self::assertSame(1,$this->audits()); }
    public function testDEL18Rollback(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user(); $before=$this->row($u); self::assertSame('sce_digital_recette_c7_test',$this->db->fetchOne('SELECT DATABASE()')); $this->db->executeStatement('RENAME TABLE permission_audit_log TO permission_audit_log_del_outage'); try { try { $this->service->deleteAccount($a,$u); self::fail('Expected storage failure'); } catch (PermissionUnavailable $e) { self::assertNotNull($e->getPrevious()); } self::assertSame($before,$this->row($u)); } finally { $this->db->executeStatement('RENAME TABLE permission_audit_log_del_outage TO permission_audit_log'); } self::assertSame(0,$this->audits()); }
    public function testDEL19Permissions(): void { [$a,$u]=$this->deleted(); $em=self::getContainer()->get('doctrine')->getManager(); $em->clear(); self::assertSame([],self::getContainer()->get(PermissionResolver::class)->effectivePermissions($em->find(User::class,$u))); }
    public function testDEL20Login(): void { [$a,$u]=$this->deleted(); $email=$this->row($u)['email']; $this->browser->request('GET','/api/auth/csrf'); self::assertSame(200,$this->browser->getResponse()->getStatusCode()); $csrf=json_decode($this->browser->getResponse()->getContent(),true,32,JSON_THROW_ON_ERROR)['token']; $this->browser->request('POST','/api/auth/login',[],[],['CONTENT_TYPE'=>'application/json','HTTP_X_CSRF_TOKEN'=>$csrf],json_encode(['email'=>$email,'password'=>$this->password],JSON_THROW_ON_ERROR)); self::assertSame(401,$this->browser->getResponse()->getStatusCode()); $this->browser->request('GET','/api/auth/me'); self::assertSame(401,$this->browser->getResponse()->getStatusCode()); }
}
