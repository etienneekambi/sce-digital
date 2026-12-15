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

final class AccountPasswordResetIntegrationTest extends \Symfony\Bundle\FrameworkBundle\Test\WebTestCase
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
    private function pair(): array { return [$this->user('ROLE_ADMIN'), $this->user()]; }
    private function reset(int $a,int $u): string { $r=$this->service->resetPassword($a,$u); self::assertTrue($r['changed']); self::assertIsString($r['temporaryPassword']); return $r['temporaryPassword']; }
    public function testRST01Ordinary(): void { $this->user('ROLE_ADMIN'); $a=$this->operator(); $u=$this->user(); $this->reset($a,$u); self::assertSame(1,(int)$this->row($u)['is_active']); }
    public function testRST02MissingActor(): void { $u=$this->user(); $this->reject(403,fn()=> $this->service->resetPassword(0,$u)); }
    public function testRST03Unauthorized(): void { $a=$this->user(); $u=$this->user(); $this->reject(403,fn()=> $this->service->resetPassword($a,$u)); }
    public function testRST04MissingTarget(): void { $a=$this->user('ROLE_ADMIN'); $this->reject(404,fn()=> $this->service->resetPassword($a,0)); }
    public function testRST05Deleted(): void { [$a,$u]=$this->pair(); $this->service->deleteAccount($a,$u); $this->reject(409,fn()=> $this->service->resetPassword($a,$u)); }
    public function testRST06PrivilegedDenied(): void { $this->user('ROLE_ADMIN'); $a=$this->operator(); $u=$this->user('ROLE_DO'); $this->reject(403,fn()=> $this->service->resetPassword($a,$u)); $v=$this->operator(); $this->reject(403,fn()=> $this->service->resetPassword($a,$v)); }
    public function testRST07PrivilegedAllowed(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user('ROLE_DO'); $this->reset($a,$u); self::assertSame(1,(int)$this->row($u)['must_change_password']); }
    public function testRST08LastAdmin(): void { $a=$this->user('ROLE_ADMIN'); $this->reject(409,fn()=> $this->service->resetPassword($a,$a)); }
    public function testRST09SecondAdmin(): void { $a=$this->user('ROLE_ADMIN'); $u=$this->user('ROLE_ADMIN'); $this->reset($a,$u); self::assertSame(0,(int)$this->row($a)['must_change_password']); self::assertSame(1,(int)$this->row($u)['must_change_password']); }
    public function testRST10Format(): void { [$a,$u]=$this->pair(); $p=$this->reset($a,$u); self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{24}$/D',$p); self::assertSame(18,strlen(base64_decode(strtr($p,'-_','+/'),true))); }
    public function testRST11Distinct(): void { [$a,$u]=$this->pair(); $p=$this->reset($a,$u); self::assertNotSame($p,$this->reset($a,$u)); }
    public function testRST12Hash(): void { [$a,$u]=$this->pair(); $old=$this->row($u)['password']; $p=$this->reset($a,$u); $hash=$this->row($u)['password']; self::assertNotSame($p,$hash); self::assertNotSame($old,$hash); self::assertTrue(password_verify($p,$hash)); }
    public function testRST13OldInvalid(): void { [$a,$u]=$this->pair(); self::assertTrue(password_verify($this->password,$this->row($u)['password'])); $this->reset($a,$u); self::assertFalse(password_verify($this->password,$this->row($u)['password'])); }
    public function testRST14NewValid(): void { [$a,$u]=$this->pair(); $p=$this->reset($a,$u); $em=self::getContainer()->get('doctrine')->getManager(); $em->clear(); $user=$em->find(User::class,$u); self::assertTrue(self::getContainer()->get('security.user_password_hasher')->isPasswordValid($user,$p)); }
    public function testRST15Mandatory(): void { [$a,$u]=$this->pair(); self::assertSame(0,(int)$this->row($u)['must_change_password']); $this->reset($a,$u); self::assertSame(1,(int)$this->row($u)['must_change_password']); }
    public function testRST16Version(): void { [$a,$u]=$this->pair(); $v=(int)$this->row($u)['security_version']; $this->reset($a,$u); self::assertSame($v+1,(int)$this->row($u)['security_version']); }
    public function testRST17Repeated(): void { [$a,$u]=$this->pair(); $v=(int)$this->row($u)['security_version']; $p=$this->reset($a,$u); $q=$this->reset($a,$u); self::assertSame($v+2,(int)$this->row($u)['security_version']); self::assertFalse(password_verify($p,$this->row($u)['password'])); self::assertTrue(password_verify($q,$this->row($u)['password'])); self::assertSame(2,$this->audits()); }
    public function testRST18Audit(): void { [$a,$u]=$this->pair(); $this->reset($a,$u); $r=$this->db->fetchAssociative('SELECT * FROM permission_audit_log'); self::assertSame($a,(int)$r['actor_id']); self::assertSame('user:'.$u,$r['target']); self::assertSame('ACCOUNT_PASSWORD_RESET',$r['action']); $before=json_decode($r['before_state'],true,32,JSON_THROW_ON_ERROR); $after=json_decode($r['after_state'],true,32,JSON_THROW_ON_ERROR); self::assertFalse($before['mustChangePassword']); self::assertTrue($after['mustChangePassword']); self::assertSame(1,$this->audits()); }
    public function testRST19NoSecretInAudit(): void { [$a,$u]=$this->pair(); $old=$this->row($u)['password']; $p=$this->reset($a,$u); $r=$this->db->fetchAssociative('SELECT * FROM permission_audit_log'); $json=json_encode($r,JSON_THROW_ON_ERROR); foreach ([$p,$old,$this->row($u)['password'],$this->password] as $secret) self::assertStringNotContainsString($secret,$json); foreach (['before_state','after_state'] as $key) { $state=json_decode($r[$key],true,32,JSON_THROW_ON_ERROR); self::assertSame(['userId','roles','active','mustChangePassword'],array_keys($state)); } }
    public function testRST20Rollback(): void { [$a,$u]=$this->pair(); $before=$this->row($u); self::assertSame('sce_digital_recette_c7_test',$this->db->fetchOne('SELECT DATABASE()')); $this->db->executeStatement('RENAME TABLE permission_audit_log TO permission_audit_log_rst_outage'); try { try { $this->service->resetPassword($a,$u); self::fail('Expected storage failure'); } catch (PermissionUnavailable $e) { self::assertNotNull($e->getPrevious()); } self::assertSame($before,$this->row($u)); } finally { $this->db->executeStatement('RENAME TABLE permission_audit_log_rst_outage TO permission_audit_log'); } self::assertSame(0,$this->audits()); }
    public function testRST21OuterTransaction(): void { [$a,$u]=$this->pair(); $before=$this->row($u); $conn=self::getContainer()->get('doctrine')->getConnection(); $conn->beginTransaction(); try { try { $this->service->resetPassword($a,$u); self::fail('Expected transaction refusal'); } catch (PermissionUnavailable $e) { self::assertStringContainsString('top-level transaction',$e->getMessage()); } } finally { $conn->rollBack(); } self::assertSame($before,$this->row($u)); self::assertSame(0,$this->audits()); }
    public function testRST22PreserveGrants(): void { [$a,$u]=$this->pair(); $this->grant($u,'profile.manage','DENY'); $before=$this->row($u); $refs=$this->db->fetchAllAssociative('SELECT * FROM user_permission ORDER BY id'); $grants=$this->db->fetchAllAssociative('SELECT * FROM role_permission ORDER BY id'); $this->reset($a,$u); $after=$this->row($u); foreach (['id','email','roles','is_active','deleted_at','deleted_by'] as $key) self::assertSame($before[$key],$after[$key]); self::assertSame($refs,$this->db->fetchAllAssociative('SELECT * FROM user_permission ORDER BY id')); self::assertSame($grants,$this->db->fetchAllAssociative('SELECT * FROM role_permission ORDER BY id')); }
}
