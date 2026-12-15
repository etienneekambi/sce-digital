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

final class UserPermissionTransactionTest extends WebTestCase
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
    public function testAuditStatesActorAndNoop(): void
    {
        $admin=$this->user('ROLE_ADMIN'); $u=$this->user('ROLE_EMPLOYEE'); $this->login($admin);
        $before=$this->detail($u);
        $items=[['code'=>'dashboard.kpi','effect'=>'ALLOW'],['code'=>'dashboard.view','effect'=>'DENY']];
        $after=$this->put($u,$items,$before['version']);
        $audit=$this->db->fetchAssociative('SELECT * FROM permission_audit_log');
        self::assertSame($admin->getId(),(int)$audit['actor_id']);
        self::assertSame('user:'.$u->getId(),$audit['target']);
        self::assertSame('USER_PERMISSION_UPDATE',$audit['action']);
        self::assertSame('{}',$audit['before_state']);
        self::assertSame(['dashboard.kpi'=>'ALLOW','dashboard.view'=>'DENY'],json_decode($audit['after_state'],true,512,JSON_THROW_ON_ERROR));
        self::assertFalse($this->put($u,array_reverse($items),$after['version'])['changed']);
        self::assertSame(1,$this->audits());
        $this->put($u,[],$after['version']);
        $last=$this->db->fetchAssociative('SELECT * FROM permission_audit_log ORDER BY id DESC LIMIT 1');
        self::assertSame(json_decode($audit['after_state'],true),json_decode($last['before_state'],true));
        self::assertSame('{}',$last['after_state']);
        self::assertSame(2,$this->audits());
    }

    public function testAuditFailureRollsBackAllChanges(): void
    {
        $this->login($this->user('ROLE_ADMIN')); $u=$this->user('ROLE_EMPLOYEE');
        $this->exception($u,'dashboard.kpi','ALLOW'); $this->exception($u,'dashboard.view','DENY');
        $before=$this->detail($u);
        $rows=$this->db->fetchAllAssociative('SELECT * FROM user_permission ORDER BY id');
        self::assertSame('sce_digital_recette_c7_test',$this->db->fetchOne('SELECT DATABASE()'));
        $this->db->executeStatement('RENAME TABLE permission_audit_log TO permission_audit_log_c7_outage');
        try {
            $this->put($u,[['code'=>'dashboard.kpi','effect'=>'DENY'],['code'=>'profile.manage','effect'=>'DENY']],$before['version'],503);
            self::assertSame($before,$this->detail($u));
            self::assertSame($rows,$this->db->fetchAllAssociative('SELECT * FROM user_permission ORDER BY id'));
        } finally {
            $this->db->executeStatement('RENAME TABLE permission_audit_log_c7_outage TO permission_audit_log');
        }
        self::assertSame(0,$this->audits());
    }

    public function testActiveSessionReceivesIndividualChanges(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $admin=$this->user('ROLE_ADMIN');
        $this->login($u); $employeeBrowser=$this->browser;
        self::assertNotContains('dashboard.kpi',$this->permissions());
        static::ensureKernelShutdown();
        $adminBrowser=static::createClient(['environment'=>'test','debug'=>true]);
        $this->browser=$adminBrowser; $this->login($admin);
        $before=$this->detail($u);
        $after=$this->put($u,[['code'=>'dashboard.kpi','effect'=>'ALLOW']],$before['version']);
        $this->browser=$employeeBrowser; self::assertContains('dashboard.kpi',$this->permissions());
        $this->browser=$adminBrowser;
        $denied=$this->put($u,[['code'=>'dashboard.kpi','effect'=>'DENY']],$after['version']);
        $this->browser=$employeeBrowser; self::assertNotContains('dashboard.kpi',$this->permissions());
        $this->browser=$adminBrowser; $this->put($u,[],$denied['version']);
        $this->browser=$employeeBrowser; self::assertNotContains('dashboard.kpi',$this->permissions());
        self::assertSame(3,$this->audits());
    }
}
