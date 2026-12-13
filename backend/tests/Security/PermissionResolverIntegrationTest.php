<?php
declare(strict_types=1);
namespace App\Tests\Security;

use App\Entity\User;
use App\Kernel;
use App\Security\Permission\DatabasePermissionSource;
use App\Security\Permission\PermissionResolver;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

final class PermissionResolverIntegrationTest extends TestCase
{
    private ?Kernel $kernel = null;
    private ?Connection $db = null;
    private ?EntityManagerInterface $em = null;
    private PermissionResolver $resolver;
    private bool $transaction = false;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        self::assertIsString($url);
        self::assertMatchesRegularExpression('~/sce_digital_recette_c4(?:\?|$)~', $url);
        (new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');
        $this->kernel = new Kernel('test', true);
        $this->kernel->boot();
        $this->em = $this->kernel->getContainer()->get('doctrine')->getManager();
        $this->db = $this->em->getConnection();
        self::assertSame('sce_digital_recette_c4_test', $this->db->fetchOne('SELECT DATABASE()'));
        foreach (['permission'=>18,'role_permission'=>47,'user_permission'=>0,'permission_audit_log'=>0,'app_user'=>0] as $table=>$count) {
            self::assertSame($count, (int)$this->db->fetchOne('SELECT COUNT(*) FROM '.$table));
        }
        $this->db->beginTransaction();
        $this->transaction = true;
        $this->resolver = new PermissionResolver(new DatabasePermissionSource($this->db));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->transaction && $this->db?->isTransactionActive()) {
                $this->db->rollBack();
            }
        } finally {
            $this->em?->clear();
            $this->kernel?->shutdown();
        }
    }

    private function user(string ...$roles): User
    {
        $u = (new User())->setEmail(bin2hex(random_bytes(8)).'@example.invalid')
            ->setPassword(password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT))
            ->setFirstName('Test')->setLastName('Integration')->setJobTitle('Test')
            ->setPhonePrimary('000000000')->setRoles($roles)->setMustChangePassword(false);
        $this->em->persist($u); $this->em->flush();
        return $u;
    }

    private function permission(string $code): int
    {
        $id = $this->db->fetchOne('SELECT id FROM permission WHERE code = ?', [$code]);
        self::assertNotFalse($id);
        return (int)$id;
    }

    private function exception(User $u, string $code, string $effect): void
    {
        $this->db->insert('user_permission', ['user_id'=>$u->getId(),'permission_id'=>$this->permission($code),'effect'=>$effect]);
    }

    public function testInitialMatrix(): void
    {
        $common = ['dashboard.view','profile.manage'];
        $employee = ['archive.view','request.create','request.view.own'];
        $director = ['archive.view','dashboard.kpi','request.view.department','request.view.all','request.approve.direction'];
        $matrix = [
            'ROLE_ADMIN'=>['archive.configure','user.manage','permission.manage'],
            'ROLE_DG'=>[...$director,'request.override'], 'ROLE_DO'=>$director,
            'ROLE_DEPARTMENT_HEAD'=>[...$employee,'request.view.department','request.approve.department'],
            'ROLE_ASSISTANT'=>[...$employee,'dashboard.timeline','request.view.all','instruction.view','instruction.execute'],
            'ROLE_ACCOUNTANT'=>[...$employee,'accounting.assign'], 'ROLE_EMPLOYEE'=>$employee,
        ];
        foreach ($matrix as $role=>$codes) {
            $expected = [...$common,...$codes]; sort($expected, SORT_STRING);
            self::assertSame($expected,$this->resolver->effectivePermissions($this->user($role)), $role);
        }
    }
    public function testCumulativeRoles(): void
    {
        $u=$this->user('ROLE_EMPLOYEE','ROLE_ACCOUNTANT');
        self::assertTrue($this->resolver->isGranted($u,'accounting.assign'));
        self::assertCount(6,$this->resolver->effectivePermissions($u));
    }
    public function testAllow(): void
    {
        $u=$this->user('ROLE_EMPLOYEE');
        self::assertFalse($this->resolver->isGranted($u,'dashboard.kpi'));
        $this->exception($u,'dashboard.kpi','ALLOW');
        self::assertTrue($this->resolver->isGranted($u,'dashboard.kpi'));
    }
    public function testDeny(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $this->exception($u,'request.create','DENY');
        self::assertFalse($this->resolver->isGranted($u,'request.create'));
    }
    public function testRevocation(): void
    {
        $u=$this->user('ROLE_EMPLOYEE');
        self::assertTrue($this->resolver->isGranted($u,'archive.view'));
        $this->db->delete('role_permission',['role'=>'ROLE_EMPLOYEE','permission_id'=>$this->permission('archive.view')]);
        self::assertFalse($this->resolver->isGranted($u,'archive.view'));
    }
    public function testRemoveException(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $this->exception($u,'request.create','DENY');
        self::assertFalse($this->resolver->isGranted($u,'request.create'));
        $this->db->delete('user_permission',['user_id'=>$u->getId(),'permission_id'=>$this->permission('request.create')]);
        self::assertTrue($this->resolver->isGranted($u,'request.create'));
    }
    public function testHardConstraints(): void
    {
        $u=$this->user('ROLE_DO','ROLE_ASSISTANT');
        foreach (['request.create','request.override','instruction.view','instruction.execute','permission.manage'] as $code) {
            $this->exception($u,$code,'ALLOW'); self::assertFalse($this->resolver->isGranted($u,$code));
        }
    }
    public function testDisabledAccount(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $u->setActive(false); $this->em->flush(); $this->em->refresh($u);
        self::assertSame([],$this->resolver->effectivePermissions($u));
    }
    public function testMandatoryPassword(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $u->setMustChangePassword(true); $this->em->flush(); $this->em->refresh($u);
        self::assertSame([],$this->resolver->effectivePermissions($u));
    }
    public function testUnknownAndSqlLikeCode(): void
    {
        $u=$this->user('ROLE_EMPLOYEE');
        foreach (['unknown.permission', "' OR 1=1 --"] as $code) self::assertFalse($this->resolver->isGranted($u,$code));
        self::assertCount(5,$this->resolver->effectivePermissions($u));
    }
    public function testConsistency(): void
    {
        $u=$this->user('ROLE_DG'); $effective=$this->resolver->effectivePermissions($u);
        foreach ($this->db->fetchFirstColumn('SELECT code FROM permission') as $code) {
            self::assertSame(in_array($code,$effective,true),$this->resolver->isGranted($u,$code));
        }
    }
    public function testRefreshedRoles(): void
    {
        $u=$this->user('ROLE_EMPLOYEE'); $u->setRoles(['ROLE_DG']); $this->em->flush(); $this->em->refresh($u);
        self::assertFalse($this->resolver->isGranted($u,'request.create'));
        self::assertTrue($this->resolver->isGranted($u,'request.override'));
    }
    public function testTiming(): void
    {
        $u=$this->user('ROLE_DG'); $this->resolver->effectivePermissions($u);
        $times=[];
        for($i=0;$i<100;$i++) { $start=hrtime(true); $codes=$this->resolver->effectivePermissions($u); $times[]=(hrtime(true)-$start)/1e6; self::assertCount(8,$codes); }
        sort($times); fwrite(STDERR,sprintf("\nMariaDB resolution n=100 median=%.3f ms p95=%.3f ms max=%.3f ms\n",($times[49]+$times[50])/2,$times[94],$times[99]));
    }
    public function testDatabaseExceptionDoesNotGrant(): void
    {
        $u=$this->user('ROLE_EMPLOYEE');
        $connection=$this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAllAssociative')->willThrowException(new \RuntimeException('Simulated database failure'));
        $this->expectException(\RuntimeException::class);
        (new PermissionResolver(new DatabasePermissionSource($connection)))->isGranted($u,'request.create');
    }
}
