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

final class PermissionResolverSqlCountTest extends TestCase
{
    private ?Kernel $kernel = null;
    private ?Connection $db = null;
    private ?EntityManagerInterface $em = null;
    private PermissionResolver $resolver;
    private bool $transaction = false;
    private SqlCountLogger $logger;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        self::assertIsString($url);
        self::assertMatchesRegularExpression('~/sce_digital_recette_c4(?:\?|$)~', $url);
        (new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');
        $this->kernel = new Kernel('test', true);
        $this->kernel->boot();
        $original = $this->kernel->getContainer()->get('doctrine')->getManager();
        self::assertSame('sce_digital_recette_c4_test', $original->getConnection()->fetchOne('SELECT DATABASE()'));
        $this->logger = new SqlCountLogger();
        $config = new \Doctrine\DBAL\Configuration();
        $config->setMiddlewares([new \Doctrine\DBAL\Logging\Middleware($this->logger)]);
        $this->db = \Doctrine\DBAL\DriverManager::getConnection($original->getConnection()->getParams(), $config);
        $this->em = new \Doctrine\ORM\EntityManager($this->db, $original->getConfiguration());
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
            $this->db?->close();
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

    private function measure(User $u, array $expected, int $iterations = 1): void
    {
        sort($expected, SORT_STRING);
        $this->logger->count = 0;
        for ($i = 0; $i < $iterations; ++$i) {
            self::assertSame($expected, $this->resolver->effectivePermissions($u));
        }
        $expectedCount = $expected === [] ? 0 : $iterations;
        self::assertSame($expectedCount, $this->logger->count);
        fwrite(STDERR, sprintf("\n%s: %d SQL executions / %d resolutions\n", static::class, $this->logger->count, $iterations));
    }
    private const EMP = ['dashboard.view','profile.manage','archive.view','request.create','request.view.own'];
    private const DG = ['dashboard.view','profile.manage','archive.view','dashboard.kpi','request.view.department','request.view.all','request.approve.direction','request.override'];
    public function testEmployee(): void { $this->measure($this->user('ROLE_EMPLOYEE'), self::EMP); }
    public function testDirector(): void { $this->measure($this->user('ROLE_DG'), self::DG); }
    public function testCumulative(): void { $this->measure($this->user('ROLE_EMPLOYEE','ROLE_ACCOUNTANT'), [...self::EMP,'accounting.assign']); }
    public function testExceptions(): void {
        $u = $this->user('ROLE_EMPLOYEE');
        $this->exception($u,'request.create','DENY');
        $this->exception($u,'dashboard.kpi','ALLOW');
        $this->measure($u, ['dashboard.view','profile.manage','archive.view','request.view.own','dashboard.kpi']);
    }
    public function testDisabled(): void { $u=$this->user('ROLE_EMPLOYEE'); $u->setActive(false); $this->em->flush(); $this->measure($u, []); }
    public function testMandatoryPassword(): void { $u=$this->user('ROLE_EMPLOYEE'); $u->setMustChangePassword(true); $this->em->flush(); $this->measure($u, []); }
    public function testHundred(): void { $this->measure($this->user('ROLE_DG'), self::DG, 100); }
}

final class SqlCountLogger extends \Psr\Log\AbstractLogger
{
    public int $count = 0;
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if (isset($context['sql'])) { ++$this->count; }
    }
}
