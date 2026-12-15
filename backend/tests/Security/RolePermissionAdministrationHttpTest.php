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

final class RolePermissionAdministrationHttpTest extends WebTestCase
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
    public function testCatalogAndMatrix(): void
    {
        $this->login($this->user('ROLE_ADMIN'));
        $catalog=$this->call(self::BASE.'/catalog',200)['permissions'];
        self::assertCount(RecipeBaseline::PERMISSIONS,$catalog);
        self::assertCount(RecipeBaseline::PERMISSIONS,array_unique(array_column($catalog,'code')));
        $roles=$this->matrix(); self::assertCount(7,$roles);
        foreach (['ROLE_ADMIN'=>6,'ROLE_DG'=>8,'ROLE_DO'=>7,'ROLE_DEPARTMENT_HEAD'=>7,'ROLE_ASSISTANT'=>9,'ROLE_ACCOUNTANT'=>6,'ROLE_EMPLOYEE'=>5] as $role=>$count) {
            self::assertCount($count,$roles[$role]['permissions']);
            self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/',$roles[$role]['version']);
        }
        self::assertStringContainsString('no-store',(string)$this->browser->getResponse()->headers->get('Cache-Control'));
    }
    public function testAnonymous(): void
    {
        $this->call(self::BASE.'/catalog',401); $this->call(self::BASE.'/roles',401);
    }
    public function testEmployeeForbidden(): void
    {
        $this->login($this->user('ROLE_EMPLOYEE'));
        $this->call(self::BASE.'/catalog',403); $this->call(self::BASE.'/roles',403);
        $this->put('ROLE_EMPLOYEE',['permissions'=>[],'version'=>str_repeat('0',64)],403);
        self::assertSame(0,$this->audits());
    }
    public function testMissingCsrf(): void
    {
        $this->login($this->user('ROLE_ADMIN'));
        $state=$this->matrix()['ROLE_EMPLOYEE']; $state['permissions'][]='dashboard.kpi';
        $this->put('ROLE_EMPLOYEE',$state,403,false);
        self::assertSame(0,$this->audits());
        self::assertNotContains('dashboard.kpi',$this->matrix()['ROLE_EMPLOYEE']['permissions']);
    }
    public function testAddRemoveAuditAndNoop(): void
    {
        $admin=$this->user('ROLE_ADMIN'); $this->login($admin);
        $before=$this->matrix()['ROLE_EMPLOYEE']; $next=$before; $next['permissions'][]='dashboard.kpi';
        $result=$this->put('ROLE_EMPLOYEE',$next); self::assertTrue($result['changed']);
        self::assertContains('dashboard.kpi',$result['permissions']);
        self::assertNotSame($before['version'],$result['version']);
        $audit=$this->db->fetchAssociative('SELECT * FROM permission_audit_log');
        self::assertSame((int)$admin->getId(),(int)$audit['actor_id']);
        self::assertSame('role:ROLE_EMPLOYEE',$audit['target']);
        self::assertSame('ROLE_PERMISSION_UPDATE',$audit['action']);
        self::assertSame($before['permissions'],json_decode($audit['before_state'],true));
        self::assertSame($result['permissions'],json_decode($audit['after_state'],true));
        $state=$this->matrix()['ROLE_EMPLOYEE']; self::assertFalse($this->put('ROLE_EMPLOYEE',$state)['changed']);
        self::assertSame(1,$this->audits());
        $state['permissions']=$before['permissions']; $restored=$this->put('ROLE_EMPLOYEE',$state);
        self::assertSame($before['permissions'],$restored['permissions']); self::assertSame(2,$this->audits());
    }
    public function testInvalidInputs(): void
    {
        $this->login($this->user('ROLE_ADMIN')); $before=$this->matrix();
        $state=$before['ROLE_EMPLOYEE']; $state['permissions'][]='unknown.permission'; $this->put('ROLE_EMPLOYEE',$state,422);
        $this->put('ROLE_UNKNOWN',$before['ROLE_EMPLOYEE'],404);
        $state=$before['ROLE_DG']; $state['permissions'][]='request.create'; $this->put('ROLE_DG',$state,422);
        self::assertSame($before,$this->matrix()); self::assertSame(0,$this->audits());
    }
    public function testLastAdminAndStaleVersion(): void
    {
        $this->login($this->user('ROLE_ADMIN')); $before=$this->matrix();
        $state=$before['ROLE_ADMIN']; $state['permissions']=array_values(array_diff($state['permissions'],['permission.manage']));
        $this->put('ROLE_ADMIN',$state,409); self::assertSame(0,$this->audits());
        $state=$before['ROLE_EMPLOYEE']; $state['permissions'][]='dashboard.kpi'; $this->put('ROLE_EMPLOYEE',$state);
        $this->put('ROLE_EMPLOYEE',$before['ROLE_EMPLOYEE'],409); self::assertSame(1,$this->audits());
        self::assertContains('dashboard.kpi',$this->matrix()['ROLE_EMPLOYEE']['permissions']);
    }
    public function testImmediateResolution(): void
    {
        $employee=$this->user('ROLE_EMPLOYEE'); $this->login($this->user('ROLE_ADMIN'));
        $state=$this->matrix()['ROLE_EMPLOYEE']; $state['permissions'][]='dashboard.kpi'; $this->put('ROLE_EMPLOYEE',$state);
        $this->call('/api/auth/logout',200,'POST',['HTTP_X_CSRF_TOKEN'=>$this->call('/api/auth/csrf',200)['token']]);
        $this->login($employee); self::assertContains('dashboard.kpi',$this->permissions());
    }
    public function testAuditFailureRollsBack(): void
    {
        $this->login($this->user('ROLE_ADMIN')); $before=$this->matrix();
        $state=$before['ROLE_EMPLOYEE']; $state['permissions'][]='dashboard.kpi';
        self::assertSame('sce_digital_recette_c7_test',$this->db->fetchOne('SELECT DATABASE()'));
        $this->db->executeStatement('RENAME TABLE permission_audit_log TO permission_audit_log_c7_outage');
        try { $this->put('ROLE_EMPLOYEE',$state,503); self::assertSame($before,$this->matrix()); }
        finally { $this->db->executeStatement('RENAME TABLE permission_audit_log_c7_outage TO permission_audit_log'); }
        self::assertSame(0,$this->audits());
    }
    public function testRestoreAndRejectAbaVersion(): void
    {
        $this->login($this->user('ROLE_ADMIN'));
        $before = $this->matrix()['ROLE_EMPLOYEE'];
        $changed = $this->put('ROLE_EMPLOYEE',['permissions'=>[...$before['permissions'],'dashboard.kpi'],'version'=>$before['version']]);
        $restored = $this->call(self::BASE.'/roles/ROLE_EMPLOYEE/restore',200,'POST',['CONTENT_TYPE'=>'application/json','HTTP_X_CSRF_TOKEN'=>$this->call('/api/auth/csrf',200)['token']],['version'=>$changed['version']]);
        self::assertSame($before['permissions'],$restored['permissions']);
        self::assertNotSame($before['version'],$restored['version']);
        $this->put('ROLE_EMPLOYEE',$before,409);
        self::assertSame(2,$this->audits());
    }
}
