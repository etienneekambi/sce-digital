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

final class AccountMutationServiceIntegrationTest extends KernelTestCase
{
    private ?Connection $db = null;
    private AccountMutationService $service;
    private array $ids = [];
    protected static function getKernelClass(): string { return Kernel::class; }
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sce_digital_recette_c7_test', RecipeDatabaseGuard::expectedDatabase());
        (new Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
        self::bootKernel(['environment'=>'test']);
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
            ->setPassword(password_hash(bin2hex(random_bytes(16)),PASSWORD_BCRYPT,['cost'=>4]))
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
    public function testAMS01MissingActor(): void { $u=$this->user(); $this->reject(403,fn()=> $this->service->setActive(0,$u,false)); }
    public function testAMS02UnauthorizedActor(): void { $a=$this->user(); $u=$this->user(); $this->reject(403,fn()=> $this->service->setActive($a,$u,false)); }
    public function testAMS03MissingTarget(): void { $a=$this->user('ROLE_ADMIN'); $this->reject(404,fn()=> $this->service->setActive($a,0,false)); }
    public function testAMS04Roles(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user(); $r=$this->service->changeRoles($a,$u,['ROLE_DO']); self::assertTrue($r['changed']); self::assertSame(['ROLE_DO'],json_decode($this->row($u)['roles'],true)); self::assertSame(1,$this->audits()); }
    public function testAMS05DoubleAuthorization(): void { $this->user('ROLE_ADMIN'); $a=$this->operator(); $u=$this->user(); $this->reject(403,fn()=> $this->service->changeRoles($a,$u,['ROLE_DO'])); }
    public function testAMS06UnknownRole(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user(); $this->reject(422,fn()=> $this->service->changeRoles($a,$u,['ROLE_UNKNOWN'])); }
    public function testAMS07Activate(): void { $this->user('ROLE_ADMIN'); $a=$this->operator(); $u=$this->user('ROLE_EMPLOYEE',false); self::assertTrue($this->service->setActive($a,$u,true)['changed']); self::assertSame(1,(int)$this->row($u)['is_active']); }
    public function testAMS08Deactivate(): void { $this->user('ROLE_ADMIN'); $a=$this->operator(); $u=$this->user(); self::assertTrue($this->service->setActive($a,$u,false)['changed']); self::assertSame(0,(int)$this->row($u)['is_active']); }
    public function testAMS09PrivilegedTarget(): void { $admin=$this->user('ROLE_ADMIN'); $a=$this->operator(); $u=$this->user('ROLE_DO'); $this->reject(403,fn()=> $this->service->setActive($a,$u,false)); $v=$this->user(); $this->grant($v,'user.manage'); $this->reject(403,fn()=> $this->service->setActive($a,$v,false)); self::assertTrue($this->service->setActive($admin,$u,false)['changed']); }
    public function testAMS10LastAdminDeactivate(): void { $a=$this->user('ROLE_ADMIN'); $this->reject(409,fn()=> $this->service->setActive($a,$a,false)); }
    public function testAMS11LastAdminRoles(): void { $a=$this->user('ROLE_ADMIN'); $this->reject(409,fn()=> $this->service->changeRoles($a,$a,['ROLE_EMPLOYEE'])); }
    public function testAMS12OtherAdmin(): void { $a=$this->user('ROLE_ADMIN'); $b=$this->user('ROLE_ADMIN'); self::assertTrue($this->service->setActive($a,$b,false)['changed']); self::assertSame(1,(int)$this->row($a)['is_active']); }
    public function testAMS13Noop(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user(); $before=$this->row($u); self::assertFalse($this->service->changeRoles($a,$u,['ROLE_USER','ROLE_EMPLOYEE'])['changed']); self::assertFalse($this->service->setActive($a,$u,true)['changed']); self::assertSame($before,$this->row($u)); self::assertSame(0,$this->audits()); }
    public function testAMS14Audit(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user(); $r=$this->service->setActive($a,$u,false); $audit=$this->db->fetchAssociative('SELECT * FROM permission_audit_log'); self::assertSame($a,(int)$audit['actor_id']); self::assertSame('user:'.$u,$audit['target']); self::assertSame('ACCOUNT_DEACTIVATE',$audit['action']); $before=json_decode($audit['before_state'],true,32,JSON_THROW_ON_ERROR); $after=json_decode($audit['after_state'],true,32,JSON_THROW_ON_ERROR); self::assertTrue($before['active']); self::assertFalse($after['active']); unset($r['changed']); self::assertSame($r,$after); self::assertSame(['userId','roles','active','mustChangePassword'],array_keys($after)); self::assertSame(1,$this->audits()); }
    public function testAMS15Rollback(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user(); $before=$this->row($u); self::assertSame('sce_digital_recette_c7_test',$this->db->fetchOne('SELECT DATABASE()')); $this->db->executeStatement('RENAME TABLE permission_audit_log TO permission_audit_log_ams_outage'); try { try { $this->service->setActive($a,$u,false); self::fail('Expected storage failure'); } catch (PermissionUnavailable $e) { self::assertNotNull($e->getPrevious()); } self::assertSame($before,$this->row($u)); } finally { $this->db->executeStatement('RENAME TABLE permission_audit_log_ams_outage TO permission_audit_log'); } self::assertSame(0,$this->audits()); }
    public function testAMS16InactivePrivileged(): void { $this->user('ROLE_ADMIN'); $a=$this->operator(); $u=$this->user('ROLE_EMPLOYEE',false); $this->grant($u,'user.manage'); $this->reject(403,fn()=> $this->service->setActive($a,$u,true)); }
    public function testAMS17RevokedActor(): void { $this->user('ROLE_ADMIN'); $a=$this->operator(); $u=$this->user(); $this->service->setActive($a,$u,false); $this->db->update('user_permission',['effect'=>'DENY'],['user_id'=>$a]); $this->reject(403,fn()=> $this->service->setActive($a,$u,true)); }
    public function testAMS18FreshPermissions(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user(); $em=self::getContainer()->get('doctrine')->getManager(); $resolver=self::getContainer()->get(PermissionResolver::class); $em->clear(); self::assertNotContains('dashboard.kpi',$resolver->effectivePermissions($em->find(User::class,$u))); $this->service->changeRoles($a,$u,['ROLE_DO']); $em->clear(); self::assertContains('dashboard.kpi',$resolver->effectivePermissions($em->find(User::class,$u))); $this->service->setActive($a,$u,false); $em->clear(); self::assertSame([],$resolver->effectivePermissions($em->find(User::class,$u))); }
}
