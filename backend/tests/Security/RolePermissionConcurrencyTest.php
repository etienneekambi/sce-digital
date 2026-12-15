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

final class RolePermissionConcurrencyTest extends WebTestCase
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

    private function call(string $path, int $status, string $method='GET', array $headers=[], ?array $body=null): array
    {
        $this->browser->request($method, $path, [], [], ['HTTP_ACCEPT'=>'application/json', ...$headers], $body===null?null:json_encode($body, JSON_THROW_ON_ERROR));
        $r=$this->browser->getResponse();
        self::assertSame($status,$r->getStatusCode(), $method.' '.$path);
        self::assertStringContainsString('application/json',(string)$r->headers->get('Content-Type'));
        return json_decode((string)$r->getContent(),true,512,JSON_THROW_ON_ERROR);
    }

    private function login(User $u): void
    {
        $csrf=$this->call('/api/auth/csrf',200)['token'];
        $this->call('/api/auth/login',200,'POST',['CONTENT_TYPE'=>'application/json','HTTP_X_CSRF_TOKEN'=>$csrf],['email'=>$u->getEmail(),'password'=>$this->password]);
    }

    private function permission(string $code): int
    {
        $id=$this->db->fetchOne('SELECT id FROM permission WHERE code=?',[$code]);
        self::assertNotFalse($id); return (int)$id;
    }

    private function exception(User $u,string $code,string $effect): void
    {
        $this->db->insert('user_permission',['user_id'=>$u->getId(),'permission_id'=>$this->permission($code),'effect'=>$effect]);
    }

    private function permissions(): array
    {
        $data=$this->call('/api/auth/permissions',200);
        self::assertStringContainsString('no-store',(string)$this->browser->getResponse()->headers->get('Cache-Control'));
        return $data['permissions'];
    }

    private const BASE = '/api/admin/permissions';
    private function matrix(): array { return $this->call(self::BASE.'/roles',200)['roles']; }
    private function put(string $role, array $state, int $status=200, bool $csrf=true): array
    {
        $headers=['CONTENT_TYPE'=>'application/json'];
        if ($csrf) $headers['HTTP_X_CSRF_TOKEN']=$this->call('/api/auth/csrf',200)['token'];
        return $this->call(self::BASE.'/roles/'.$role,$status,'PUT',$headers,$state);
    }
    private function audits(): int { return (int)$this->db->fetchOne('SELECT COUNT(*) FROM permission_audit_log'); }
    public function testActiveSessionReceivesGrantAndRevocation(): void
    {
        $employee=$this->user('ROLE_EMPLOYEE'); $admin=$this->user('ROLE_ADMIN');
        $this->login($employee); $employeeBrowser=$this->browser;
        self::assertNotContains('dashboard.kpi',$this->permissions());
        static::ensureKernelShutdown();
        $adminBrowser=static::createClient(['environment'=>'test','debug'=>true]);
        $this->browser=$adminBrowser; $this->login($admin);
        $before=$this->matrix()['ROLE_EMPLOYEE']; $next=$before; $next['permissions'][]='dashboard.kpi';
        $changed=$this->put('ROLE_EMPLOYEE',$next);
        $this->browser=$employeeBrowser;
        self::assertContains('dashboard.kpi',$this->permissions());
        $this->browser=$adminBrowser;
        $this->put('ROLE_EMPLOYEE',['permissions'=>$before['permissions'],'version'=>$changed['version']]);
        $this->browser=$employeeBrowser;
        self::assertNotContains('dashboard.kpi',$this->permissions());
        self::assertSame(2,$this->audits());
    }

    public function testConcurrentWriterWaitsAndRejectsStaleVersion(): void
    {
        $admin=$this->user('ROLE_ADMIN'); $this->login($admin);
        $before=$this->matrix()['ROLE_EMPLOYEE'];
        $first=$before['permissions']; $first[]='dashboard.kpi';
        $second=$before['permissions']; $second[]='user.manage';
        $service=new \App\Security\Permission\RolePermissionAdministration($this->db);
        $out=tempnam(sys_get_temp_dir(),'sce-c7-out-'); $err=tempnam(sys_get_temp_dir(),'sce-c7-err-');
        $process=null; $pipes=[];
        try {
            $this->db->beginTransaction();
            $service->replace($admin->getId(),'ROLE_EMPLOYEE',$first,$before['version']);
            $process=proc_open([PHP_BINARY,__DIR__.'/fixtures/c7-concurrent-worker.php'],[0=>['pipe','r'],1=>['file',$out,'w'],2=>['file',$err,'w']],$pipes);
            self::assertIsResource($process);
            fwrite($pipes[0],json_encode(['params'=>$this->db->getParams(),'actor'=>$admin->getId(),'codes'=>$second,'version'=>$before['version']],JSON_THROW_ON_ERROR)); fclose($pipes[0]); unset($pipes[0]);
            $observer=DriverManager::getConnection($this->db->getParams());
            try {
                $deadline=microtime(true)+10; $waiting=false;
                do {
                    $lines=file($out,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) ?: [];
                    if (isset($lines[0]) && preg_match('/^READY (\d+)$/D',$lines[0],$m)) {
                        $waiting=(int)$observer->fetchOne('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id WHERE t.trx_mysql_thread_id=?',[(int)$m[1]])>0;
                    }
                    if ($waiting) break;
                    usleep(100000);
                } while (microtime(true)<$deadline && proc_get_status($process)['running']);
                self::assertTrue($waiting,'No observed InnoDB lock wait');
                $this->db->commit();
                $deadline=microtime(true)+15;
                do { $status=proc_get_status($process); if (!$status['running']) break; usleep(100000); } while(microtime(true)<$deadline);
                self::assertFalse($status['running'],'Worker timeout');
                self::assertStringContainsString('RESULT 409',(string)file_get_contents($out));
                $state=$this->matrix()['ROLE_EMPLOYEE']; sort($first,SORT_STRING);
                self::assertSame($first,$state['permissions']);
                self::assertSame(1,$this->audits());
                $audit=$this->db->fetchAssociative('SELECT * FROM permission_audit_log');
                self::assertSame($before['permissions'],json_decode($audit['before_state'],true));
                self::assertSame($first,json_decode($audit['after_state'],true));
            } finally { $observer->close(); }
        } finally {
            if ($this->db->isTransactionActive()) $this->db->rollBack();
            foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
            if (is_resource($process)) { if (proc_get_status($process)['running']) proc_terminate($process); proc_close($process); }
            @unlink($out); @unlink($err);
        }
    }
}
