<?php
declare(strict_types=1);
namespace App\Tests\Security;

use App\Entity\User;
use App\Kernel;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Dotenv\Dotenv;

final class UserPermissionConcurrencyTest extends WebTestCase
{
    private ?Connection $db = null;
    private KernelBrowser $browser;
    private array $ids = [];
    private ?array $baseline = null;
    private string $password;

    protected static function getKernelClass(): string { return Kernel::class; }

    protected function setUp(): void
    {
        parent::setUp();
        $url = getenv('DATABASE_URL');
        self::assertIsString($url);
        self::assertMatchesRegularExpression('~/sce_digital_recette_c7(?:\?|$)~', $url);
        (new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');
        $this->browser = static::createClient(['environment'=>'test', 'debug'=>true]);
        $original = static::getContainer()->get('doctrine')->getConnection();
        self::assertSame('sce_digital_recette_c7_test', $original->fetchOne('SELECT DATABASE()'));
        $db = DriverManager::getConnection($original->getParams());
        self::assertSame('sce_digital_recette_c7_test', $db->fetchOne('SELECT DATABASE()'));

        foreach (RecipeBaseline::COUNTS as $table=>$count) {
            self::assertSame($count, (int)$db->fetchOne('SELECT COUNT(*) FROM '.$table), $table);
        }
        $this->baseline = $db->fetchAllAssociative('SELECT * FROM role_permission');
        $this->db = $db;
        $this->password = bin2hex(random_bytes(16));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->db !== null) {
                $this->db->transactional(function () {
                    $this->db->executeStatement('DELETE FROM permission_audit_log');
                    $this->db->executeStatement('DELETE FROM user_permission');
                    $this->db->executeStatement('DELETE FROM role_permission');
                    foreach ($this->baseline as $grant) $this->db->insert('role_permission', $grant);
                });
                foreach ($this->ids as $id) $this->db->delete('app_user', ['id'=>$id]);
            }
        } finally {
            $this->db?->close();
            parent::tearDown();
        }
    }

    private function user(string ...$roles): User
    {
        $em = static::getContainer()->get('doctrine')->getManager();
        $u = (new User())->setEmail('c7-'.bin2hex(random_bytes(8)).'@example.invalid')
            ->setPassword(password_hash($this->password, PASSWORD_BCRYPT, ['cost'=>4]))
            ->setFirstName('Test')->setLastName('C7')->setJobTitle('Test')
            ->setPhonePrimary('000000000')->setRoles($roles)->setMustChangePassword(false);
        $em->persist($u); $em->flush(); $this->ids[] = $u->getId();
        return $u;
    }

    private function race(string $scenario): void
    {
        $a=$this->user('ROLE_ADMIN')->getId();
        $b=$this->user('ROLE_ADMIN')->getId();
        $employee=$this->user('ROLE_EMPLOYEE')->getId();
        $u=new \App\Security\Permission\UserPermissionAdministration($this->db);
        $r=new \App\Security\Permission\RolePermissionAdministration($this->db);
        $allow=static fn(string $code): array => [['code'=>$code,'effect'=>'ALLOW']];
        $deny=static fn(string $code): array => [['code'=>$code,'effect'=>'DENY']];
        $target=$employee; $actor=$a; $expected=409;
        if ($scenario==='last') {
            $u->replace($a,$a,$allow('permission.manage'),$u->detail($a,$a)['version']);
            $target=$a;
        }
        if ($scenario==='actor') $actor=$b;
        $before=$u->detail($a,$target);
        $role=$r->roles($a);
        $adminCodes=array_values(array_diff($role['ROLE_ADMIN']['permissions'],['permission.manage']));
        $employeeCodes=[...$role['ROLE_EMPLOYEE']['permissions'],'dashboard.kpi'];
        $second=$allow('user.manage');
        if ($scenario==='last') $second=[];
        if ($scenario==='actor') $expected=403;
        $baselineAudit=(int)$this->db->fetchOne('SELECT COUNT(*) FROM permission_audit_log');
        $out=tempnam(sys_get_temp_dir(),'sce-e4-out-'); $err=tempnam(sys_get_temp_dir(),'sce-e4-err-');
        $process=null; $pipes=[]; $observer=null;
        try {
            $this->db->beginTransaction();
            if ($scenario==='same') $u->replace($a,$employee,$allow('dashboard.kpi'),$before['version']);
            if ($scenario==='role') $r->replace($a,'ROLE_EMPLOYEE',$employeeCodes,$role['ROLE_EMPLOYEE']['version']);
            if ($scenario==='last') {
                // First revoke inherited administration, preserving A's individual ALLOW.
                $r->replace($a,'ROLE_ADMIN',$adminCodes,$role['ROLE_ADMIN']['version']);
                // Use the post-change version to exercise the invariant, not stale version.
                $before=$u->detail($a,$a);
            }
            if ($scenario==='actor') $u->replace($a,$b,$deny('permission.manage'),$u->detail($a,$b)['version']);
            $process=proc_open([PHP_BINARY,__DIR__.'/fixtures/c7-user-concurrent-worker.php'],[0=>['pipe','r'],1=>['file',$out,'w'],2=>['file',$err,'w']],$pipes);
            self::assertIsResource($process);
            fwrite($pipes[0],json_encode(['params'=>$this->db->getParams(),'actor'=>$actor,'target'=>$target,'exceptions'=>$second,'version'=>$before['version']],JSON_THROW_ON_ERROR)); fclose($pipes[0]); unset($pipes[0]);
            $observer=DriverManager::getConnection($this->db->getParams());
            self::assertSame('sce_digital_recette_c7_test',$observer->fetchOne('SELECT DATABASE()'));
            $deadline=microtime(true)+10; $waiting=false;
            do {
                $lines=file($out,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) ?: [];
                if (isset($lines[0]) && preg_match('/^READY (\d+)$/D',$lines[0],$m)) {
                    $waiting=(int)$observer->fetchOne('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id WHERE t.trx_mysql_thread_id=?',[(int)$m[1]])>0;
                }
                if ($waiting) break;
                usleep(100000);
            } while(microtime(true)<$deadline && proc_get_status($process)['running']);
            self::assertTrue($waiting,'No observed InnoDB lock wait');
            $this->db->commit();
            $deadline=microtime(true)+15;
            do { $status=proc_get_status($process); if (!$status['running']) break; usleep(100000); } while(microtime(true)<$deadline);
            self::assertFalse($status['running'],'Worker timeout');
            self::assertStringContainsString('RESULT '.$expected,(string)file_get_contents($out));
            self::assertSame($baselineAudit+1,(int)$this->db->fetchOne('SELECT COUNT(*) FROM permission_audit_log'));
            $state=$u->detail($a,$target);
            $effects=array_column($state['permissions'],'exception','code');
            if ($scenario==='same') self::assertSame('ALLOW',$effects['dashboard.kpi']);
            if ($scenario==='role') self::assertContains('dashboard.kpi',$r->roles($a)['ROLE_EMPLOYEE']['permissions']);
            if ($scenario==='last') { self::assertSame('ALLOW',$effects['permission.manage']); self::assertNotContains('permission.manage',$r->roles($a)['ROLE_ADMIN']['permissions']); }
            if ($scenario==='actor') { $other=$u->detail($a,$b); self::assertSame('DENY',array_column($other['permissions'],'exception','code')['permission.manage']); }
            self::assertNull($effects['user.manage']);
        } finally {
            if ($this->db->isTransactionActive()) $this->db->rollBack();
            foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
            if (is_resource($process)) { if (proc_get_status($process)['running']) proc_terminate($process); proc_close($process); }
            $observer?->close(); @unlink($out); @unlink($err);
        }
    }
    public function testConcurrentIndividualWriters(): void { $this->race('same'); }
    public function testInheritedChangeInvalidatesVersion(): void { $this->race('role'); }
    public function testLastAdministratorPreserved(): void { $this->race('last'); }
    public function testActorLosesAuthorizationWhileWaiting(): void { $this->race('actor'); }
}
