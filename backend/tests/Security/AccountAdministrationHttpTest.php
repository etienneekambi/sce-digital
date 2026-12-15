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

final class AccountAdministrationHttpTest extends WebTestCase
{
    private ?Connection $db = null;
    private KernelBrowser $browser;
    private array $ids = [];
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
                    $this->db->executeStatement('DELETE FROM app_user');
                });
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

    private function write(string $method,string $path,int $status,?array $body=null,bool $csrf=true): array
    {
        $headers=['CONTENT_TYPE'=>'application/json'];
        if ($csrf) $headers['HTTP_X_CSRF_TOKEN']=$this->call('/api/auth/csrf',200)['token'];
        return $this->call($path,$status,$method,$headers,$body);
    }
    private function payload(): array
    {
        return ['email'=>'b3-'.bin2hex(random_bytes(8)).'@example.invalid','firstName'=>'Recette','lastName'=>'B3','jobTitle'=>'Test','phonePrimary'=>'000000000'];
    }
    private function auditCount(): int { return (int)$this->db->fetchOne('SELECT COUNT(*) FROM permission_audit_log'); }
    public function testAnonymousAndEmployeeDenied(): void
    {
        $this->call('/api/admin/users',401);
        $this->login($this->user('ROLE_EMPLOYEE'));
        $this->call('/api/admin/users',403);
        $this->call('/api/admin/audit',403);
        $this->write('POST','/api/admin/users',403,$this->payload());
        self::assertSame(0,$this->auditCount());
    }
    public function testCreateListDuplicateAndAudit(): void
    {
        $this->login($this->user('ROLE_ADMIN'));
        $p=$this->payload();
        $r=$this->write('POST','/api/admin/users',201,$p);
        $id=$r['userId']; $secret=$r['temporaryPassword'];
        self::assertTrue($r['mustChangePassword']);
        self::assertSame(['ROLE_EMPLOYEE'],$r['roles']);
        self::assertTrue(password_verify($secret,$this->db->fetchOne('SELECT password FROM app_user WHERE id=?',[$id])));
        $list=$this->call('/api/admin/users',200)['users'];
        self::assertCount(2,$list);
        self::assertStringNotContainsString($secret,json_encode($list));
        $this->write('POST','/api/admin/users',409,$p);
        $audit=$this->call('/api/admin/audit',200)['audits'];
        self::assertCount(1,$audit); self::assertSame('ACCOUNT_CREATE',$audit[0]['action']);
        self::assertStringNotContainsString($secret,json_encode($audit));
        self::assertStringContainsString('no-store',(string)$this->browser->getResponse()->headers->get('Cache-Control'));
    }
    public function testProfileValidationAndNoop(): void
    {
        $admin=$this->user('ROLE_ADMIN'); $target=$this->user('ROLE_EMPLOYEE'); $this->login($admin);
        $path='/api/admin/users/'.$target->getId();
        $this->write('PATCH',$path,422,['sessionTimeout'=>4]);
        $this->write('PATCH',$path,409,['email'=>$admin->getEmail()]);
        $this->write('PATCH',$path,400,['password'=>'forbidden']);
        self::assertSame(0,$this->auditCount());
        $email=$this->payload()['email'];
        $version=(int)$this->db->fetchOne('SELECT security_version FROM app_user WHERE id=?',[$target->getId()]);
        $data=['email'=>$email,'firstName'=>'Modifie','sessionTimeout'=>45];
        self::assertTrue($this->write('PATCH',$path,200,$data)['changed']);
        self::assertFalse($this->write('PATCH',$path,200,$data)['changed']);
        self::assertSame($email,$this->db->fetchOne('SELECT email FROM app_user WHERE id=?',[$target->getId()]));
        self::assertSame($version+1,(int)$this->db->fetchOne('SELECT security_version FROM app_user WHERE id=?',[$target->getId()]));
        self::assertSame(1,$this->auditCount());
    }
    public function testRolesActivationResetDeletion(): void
    {
        $admin=$this->user('ROLE_ADMIN'); $target=$this->user('ROLE_EMPLOYEE'); $this->login($admin);
        $id=$target->getId(); $path='/api/admin/users/'.$id;
        self::assertTrue($this->write('PUT',$path.'/roles',200,['roles'=>['ROLE_ASSISTANT']])['changed']);
        self::assertFalse($this->write('PUT',$path.'/active',200,['active'=>false])['active']);
        self::assertTrue($this->write('PUT',$path.'/active',200,['active'=>true])['active']);
        $reset=$this->write('POST',$path.'/reset-password',200);
        self::assertTrue($reset['mustChangePassword']);
        self::assertTrue(password_verify($reset['temporaryPassword'],$this->db->fetchOne('SELECT password FROM app_user WHERE id=?',[$id])));
        self::assertTrue($this->write('DELETE',$path,200)['changed']);
        self::assertNotNull($this->db->fetchOne('SELECT deleted_at FROM app_user WHERE id=?',[$id]));
        self::assertFalse($this->write('DELETE',$path,200)['changed']);
        self::assertSame(5,$this->auditCount());
        $this->write('PUT','/api/admin/users/'.$admin->getId().'/active',409,['active'=>false]);
        self::assertSame(5,$this->auditCount());
    }
    public function testCsrfAndMalformedJson(): void
    {
        $this->login($this->user('ROLE_ADMIN'));
        $this->write('POST','/api/admin/users',403,$this->payload(),false);
        $token=$this->call('/api/auth/csrf',200)['token'];
        foreach (['{','[]','{"email":"x","unexpected":true}'] as $raw) {
            $this->browser->request('POST','/api/admin/users',[],[],['CONTENT_TYPE'=>'application/json','HTTP_X_CSRF_TOKEN'=>$token],$raw);
            self::assertSame(400,$this->browser->getResponse()->getStatusCode());
        }
        self::assertSame(0,$this->auditCount());
    }
    public function testAbsoluteExpirationWithRecentActivity(): void
    {
        $this->login($this->user('ROLE_ADMIN'));
        $this->call('/api/auth/me',200);
        $session=static::getContainer()->get('session.factory')->createSession();
        $cookie=$this->browser->getCookieJar()->get($session->getName());
        self::assertNotNull($cookie, 'Authenticated session cookie missing');
        $session->setId($cookie->getValue());
        $session->start();
        self::assertIsInt($session->get('sce_authenticated_at'));
        self::assertIsInt($session->get('sce_security_version'));
        $session->set('sce_authenticated_at',time()-43201);
        $session->set('sce_last_activity',time());
        $session->save();
        $this->call('/api/auth/me',401);
    }
    public function testDeactivationRevokesExistingSession(): void
    {
        $admin=$this->user('ROLE_ADMIN'); $employee=$this->user('ROLE_EMPLOYEE');
        $this->login($employee); $this->call('/api/auth/me',200);
        $employeeBrowser=$this->browser;
        static::ensureKernelShutdown();
        $this->browser=static::createClient(['environment'=>'test','debug'=>true]);
        $this->login($admin);
        $this->write('PUT','/api/admin/users/'.$employee->getId().'/active',200,['active'=>false]);
        $this->write('PUT','/api/admin/users/'.$employee->getId().'/active',200,['active'=>true]);
        $this->browser=$employeeBrowser;
        $this->call('/api/auth/me',401);
    }
}
