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

final class PermissionUnavailableHttpTest extends WebTestCase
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

    public function testPermissionStorageFailureAndRecovery(): void
    {
        $u = $this->user('ROLE_ADMIN');
        $this->login($u);
        $this->call('/api/profile', 200);
        $before = $this->permissions();
        self::assertContains('profile.manage', $before);
        self::assertSame('sce_digital_recette_c5_test', $this->db->fetchOne('SELECT DATABASE()'));
        self::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'role_permission_c5_outage'"));
        $this->db->executeStatement('RENAME TABLE role_permission TO role_permission_c5_outage');
        try {
            foreach (['/api/auth/permissions', '/api/profile'] as $path) {
                $data = $this->call($path, 503);
                self::assertSame(['error' => 'Service d’autorisation temporairement indisponible.'], $data);
                self::assertStringContainsString('no-store', (string) $this->browser->getResponse()->headers->get('Cache-Control'));
            }
            $this->call('/api/auth/me', 200);
        } finally {
            $this->db->executeStatement('RENAME TABLE role_permission_c5_outage TO role_permission');
        }
        self::assertSame($before, $this->permissions());
        $this->call('/api/profile', 200);
    }
}
