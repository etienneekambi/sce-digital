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

final class PermissionHttpIntegrationTest extends WebTestCase
{
    private ?Connection $db = null;
    private KernelBrowser $browser;
    private array $ids = [];
    private ?array $removedGrant = null;
    private string $password;

    protected static function getKernelClass(): string { return Kernel::class; }

    protected function setUp(): void
    {
        parent::setUp();
        $url = getenv('DATABASE_URL');
        self::assertIsString($url);
        self::assertMatchesRegularExpression('~/sce_digital_recette_c5(?:\?|$)~', $url);
        (new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');
        $this->browser = static::createClient(['environment'=>'test', 'debug'=>true]);
        $original = static::getContainer()->get('doctrine')->getConnection();
        self::assertSame('sce_digital_recette_c5_test', $original->fetchOne('SELECT DATABASE()'));
        $db = DriverManager::getConnection($original->getParams());
        self::assertSame('sce_digital_recette_c5_test', $db->fetchOne('SELECT DATABASE()'));
        $this->db = $db;
        foreach (['permission'=>18,'role_permission'=>47,'user_permission'=>0,'permission_audit_log'=>0,'app_user'=>0] as $table=>$count) {
            self::assertSame($count, (int)$db->fetchOne('SELECT COUNT(*) FROM '.$table), $table);
        }
        $this->password = bin2hex(random_bytes(16));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->db !== null) {
                if ($this->removedGrant !== null) $this->db->insert('role_permission', $this->removedGrant);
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
        $u = (new User())->setEmail('c5-'.bin2hex(random_bytes(8)).'@example.invalid')
            ->setPassword(password_hash($this->password, PASSWORD_BCRYPT, ['cost'=>4]))
            ->setFirstName('Test')->setLastName('C5')->setJobTitle('Test')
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

    public function testIndividualRevocationAndRestoration(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $this->login($u);
        $this->call('/api/profile',200);
        $this->exception($u,'profile.manage','DENY');
        $this->call('/api/profile',403);
        self::assertNotContains('profile.manage',$this->permissions());
        $this->call('/api/auth/me',200);
        $this->db->delete('user_permission',['user_id'=>$u->getId(),'permission_id'=>$this->permission('profile.manage')]);
        $this->call('/api/profile',200);
        self::assertContains('profile.manage',$this->permissions());
    }

    public function testInheritedRevocationAndRestoration(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $this->login($u);
        $this->call('/api/profile',200);
        $grant=$this->db->fetchAssociative('SELECT * FROM role_permission WHERE role=? AND permission_id=?',['ROLE_EMPLOYEE',$this->permission('profile.manage')]);
        self::assertIsArray($grant);
        self::assertSame(1,$this->db->delete('role_permission',['id'=>$grant['id']]));
        $this->removedGrant=$grant;
        $this->call('/api/profile',403);
        self::assertNotContains('profile.manage',$this->permissions());
        $this->db->insert('role_permission',$grant); $this->removedGrant=null;
        $this->call('/api/profile',200);
    }

    public function testRoleChangeDuringSession(): void
    {
        $u=$this->user('ROLE_DG'); $this->login($u);
        self::assertContains('request.override',$this->permissions());
        $this->db->update('app_user',['roles'=>json_encode(['ROLE_EMPLOYEE'])],['id'=>$u->getId()]);
        $this->browser->request('GET','/api/auth/permissions');
        $status=$this->browser->getResponse()->getStatusCode();
        self::assertContains($status,[200,401]);
        if ($status===401) $this->login($u);
        $rights=$this->permissions();
        self::assertNotContains('request.override',$rights);
        self::assertContains('request.create',$rights);
    }

    public function testDisabledDuringSession(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $this->login($u);
        $this->db->update('app_user',['is_active'=>0],['id'=>$u->getId()]);
        $this->call('/api/auth/permissions',401);
        $this->call('/api/profile',401);
    }

    public function testMandatoryPasswordDuringSession(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $this->login($u);
        $this->db->update('app_user',['must_change_password'=>1],['id'=>$u->getId()]);
        $this->call('/api/auth/permissions',403);
        $this->call('/api/profile',403);
        self::assertTrue($this->call('/api/auth/me',200)['mustChangePassword']);
    }

    public function testOtherUserAndHardConstraints(): void
    {
        $u=$this->user('ROLE_DG','ROLE_ASSISTANT'); $other=$this->user('ROLE_ADMIN');
        foreach (['request.create','instruction.view','instruction.execute','permission.manage'] as $code) $this->exception($u,$code,'ALLOW');
        $this->login($u); $rights=$this->permissions();
        foreach (['request.create','instruction.view','instruction.execute','permission.manage'] as $code) self::assertNotContains($code,$rights);
        self::assertContains('request.override',$rights);
        self::assertSame($rights,$this->call('/api/auth/permissions?userId='.$other->getId(),200)['permissions']);
    }

    public function testAnonymousAndCsrf(): void
    {
        foreach (['/api/auth/permissions','/api/profile'] as $path) $this->call($path,401);
        $u=$this->user('ROLE_EMPLOYEE'); $this->login($u);
        $this->call('/api/auth/activity',403,'POST');
        $this->call('/api/auth/activity',403,'POST',['HTTP_X_CSRF_TOKEN'=>'invalid']);
        $csrf=$this->call('/api/auth/csrf',200)['token'];
        $this->call('/api/auth/logout',200,'POST',['HTTP_X_CSRF_TOKEN'=>$csrf]);
        $this->call('/api/auth/permissions',401);
    }
}
