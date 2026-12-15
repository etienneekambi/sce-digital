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

final class UserPermissionAdministrationHttpTest extends WebTestCase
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
                     $this->db->executeStatement('DELETE FROM user_permission');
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

    private const BASE = '/api/admin/permissions/users';
    private function detail(User $u): array
    {
        return $this->call(self::BASE.'/'.$u->getId(), 200);
    }
    private function put(User $u, array $exceptions, string $version, int $status=200, bool $csrf=true): array
    {
        $headers=['CONTENT_TYPE'=>'application/json'];
        if ($csrf) $headers['HTTP_X_CSRF_TOKEN']=$this->call('/api/auth/csrf',200)['token'];
        return $this->call(self::BASE.'/'.$u->getId(),$status,'PUT',$headers,['exceptions'=>$exceptions,'version'=>$version]);
    }
    private function row(array $state,string $code): array
    {
        return array_column($state['permissions'],null,'code')[$code];
    }
    private function audits(): int { return (int)$this->db->fetchOne('SELECT COUNT(*) FROM permission_audit_log'); }
    public function testListAndDetail(): void
    {
        $admin=$this->user('ROLE_ADMIN'); $employee=$this->user('ROLE_EMPLOYEE'); $this->login($admin);
        $list=$this->call(self::BASE,200)['users']; self::assertCount(2,$list);
        $row=array_column($list,null,'id')[$employee->getId()];
        self::assertSame($employee->getEmail(),$row['email']);
        self::assertArrayNotHasKey('password',$row); self::assertArrayNotHasKey('phonePrimary',$row);
        $state=$this->detail($employee); self::assertSame($employee->getId(),$state['userId']);
        self::assertCount(RecipeBaseline::PERMISSIONS,$state['permissions']); self::assertCount(RecipeBaseline::PERMISSIONS,array_unique(array_column($state['permissions'],'code')));
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/',$state['version']);
        self::assertTrue($this->row($state,'dashboard.view')['effective']);
        self::assertFalse($this->row($state,'permission.manage')['editable']);
        self::assertStringContainsString('no-store',(string)$this->browser->getResponse()->headers->get('Cache-Control'));
    }
    public function testAllowDenyAndInheritance(): void
    {
        $this->login($this->user('ROLE_ADMIN')); $u=$this->user('ROLE_EMPLOYEE'); $before=$this->detail($u);
        $allow=$this->put($u,[['code'=>'dashboard.kpi','effect'=>'ALLOW']],$before['version']);
        self::assertTrue($allow['changed']); self::assertTrue($this->row($allow,'dashboard.kpi')['effective']);
        self::assertSame('ALLOW',$this->row($allow,'dashboard.kpi')['exception']);
        $deny=$this->put($u,[['code'=>'dashboard.kpi','effect'=>'DENY'],['code'=>'dashboard.view','effect'=>'DENY']],$allow['version']);
        self::assertFalse($this->row($deny,'dashboard.kpi')['effective']); self::assertFalse($this->row($deny,'dashboard.view')['effective']);
        $restored=$this->put($u,[],$deny['version']); self::assertTrue($this->row($restored,'dashboard.view')['effective']);
        self::assertFalse($this->row($restored,'dashboard.kpi')['effective']); self::assertNull($this->row($restored,'dashboard.kpi')['exception']);
        self::assertSame($before['permissions'],$restored['permissions']);
        self::assertCount(4,array_unique([$before['version'],$allow['version'],$deny['version'],$restored['version']]));
        $this->put($u,[],$before['version'],409);
        self::assertSame($restored['version'],$this->detail($u)['version']);
        self::assertSame(3,$this->audits());
    }
    public function testAnonymous(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $this->call(self::BASE,401); $this->call(self::BASE.'/'.$u->getId(),401);
        $this->put($u,[],str_repeat('0',64),401,false);
    }
    public function testEmployeeForbidden(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $this->login($u); $this->call(self::BASE,403); $this->call(self::BASE.'/'.$u->getId(),403);
        $this->put($u,[],str_repeat('0',64),403); self::assertSame(0,$this->audits());
    }
    public function testMissingCsrf(): void
    {
        $this->login($this->user('ROLE_ADMIN')); $u=$this->user('ROLE_EMPLOYEE'); $state=$this->detail($u);
        $this->put($u,[['code'=>'dashboard.kpi','effect'=>'ALLOW']],$state['version'],403,false);
        self::assertSame($state,$this->detail($u)); self::assertSame(0,$this->audits());
    }
    public function testUnknownUser(): void
    {
        $this->login($this->user('ROLE_ADMIN')); $this->call(self::BASE.'/2147483647',404);
        $this->call(self::BASE.'/2147483647',404,'PUT',['CONTENT_TYPE'=>'application/json','HTTP_X_CSRF_TOKEN'=>$this->call('/api/auth/csrf',200)['token']],['exceptions'=>[],'version'=>str_repeat('0',64)]);
    }
    public function testInvalidExceptions(): void
    {
        $this->login($this->user('ROLE_ADMIN')); $u=$this->user('ROLE_EMPLOYEE'); $state=$this->detail($u); $v=$state['version'];
        $this->put($u,[['code'=>'unknown.permission','effect'=>'ALLOW']],$v,422);
        $this->put($u,[['code'=>'permission.manage','effect'=>'ALLOW']],$v,422);
        $this->put($u,[['code'=>'dashboard.view','effect'=>'ALLOW'],['code'=>'dashboard.view','effect'=>'DENY']],$v,400);
        $this->put($u,[['code'=>'dashboard.view','effect'=>'INVALID']],$v,400);
        self::assertSame($state,$this->detail($u)); self::assertSame(0,$this->audits());
    }
    public function testStaleVersionAndNoop(): void
    {
        $this->login($this->user('ROLE_ADMIN')); $u=$this->user('ROLE_EMPLOYEE'); $state=$this->detail($u);
        $exceptions=[['code'=>'dashboard.kpi','effect'=>'ALLOW']]; $after=$this->put($u,$exceptions,$state['version']);
        $this->put($u,[],$state['version'],409); self::assertFalse($this->put($u,$exceptions,$after['version'])['changed']);
        self::assertSame(1,$this->audits()); self::assertSame($after['version'],$this->detail($u)['version']);
    }
    public function testLastAdministrator(): void
    {
        $admin=$this->user('ROLE_ADMIN'); $this->login($admin); $state=$this->detail($admin);
        $this->put($admin,[['code'=>'permission.manage','effect'=>'DENY']],$state['version'],409);
        self::assertSame($state,$this->detail($admin)); self::assertSame(0,$this->audits());
    }
    public function testRestoreAndRejectAbaVersion(): void
    {
        $this->login($this->user('ROLE_ADMIN'));
        $u=$this->user('ROLE_EMPLOYEE'); $before=$this->detail($u);
        $changed=$this->put($u,[['code'=>'dashboard.kpi','effect'=>'ALLOW']],$before['version']);
        $restored=$this->call(self::BASE.'/'.$u->getId().'/restore',200,'POST',['CONTENT_TYPE'=>'application/json','HTTP_X_CSRF_TOKEN'=>$this->call('/api/auth/csrf',200)['token']],['version'=>$changed['version']]);
        self::assertSame($before['permissions'],$restored['permissions']);
        self::assertNotSame($before['version'],$restored['version']);
        $this->put($u,[],$before['version'],409);
        self::assertSame(2,$this->audits());
    }
    public function testLastAdministratorUserManage(): void
    {
        $admin=$this->user('ROLE_ADMIN'); $this->login($admin); $state=$this->detail($admin);
        $this->put($admin,[['code'=>'user.manage','effect'=>'DENY']],$state['version'],409);
        self::assertSame($state,$this->detail($admin)); self::assertSame(0,$this->audits());
    }
    public function testPartialAdministratorCannotWriteOrRestore(): void
    {
        $this->user('ROLE_ADMIN'); $admin=$this->user('ROLE_ADMIN');
        $this->exception($admin,'user.manage','DENY'); $this->login($admin);
        $state=$this->detail($admin);
        $this->put($admin,[],$state['version'],403);
        $this->call(self::BASE.'/'.$admin->getId().'/restore',403,'POST',['CONTENT_TYPE'=>'application/json','HTTP_X_CSRF_TOKEN'=>$this->call('/api/auth/csrf',200)['token']],['version'=>$state['version']]);
        self::assertSame($state,$this->detail($admin)); self::assertSame(0,$this->audits());
    }
}
